<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\BotPollCommand;
use App\Command\BotWebhookCommand;
use App\Order\Dialog\OrderDialog;
use App\Recruitment\Recruitment;
use App\Season\HistoryRepository;
use App\Season\PlayerInfo;
use App\Telegram\BotApiException;
use App\Telegram\CallbackHandler;
use App\Telegram\FallbackHandler;
use App\Telegram\UpdateRouter;
use App\Tests\Telegram\RecordingBotApi;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class BotCommandsTest extends TestCase
{
    private const SECRET = 'test-secret-long-enough';

    #[TestDox('bot:poll --once отвечает на сообщение и подтверждает разобранное')]
    public function testPollOnce(): void
    {
        $api = new RecordingBotApi([
            ['update_id' => 10, 'message' => ['chat' => ['id' => 42, 'type' => 'private'], 'text' => '/start']],
            ['update_id' => 11],
        ]);

        self::assertSame(Command::SUCCESS, self::poll($api)->execute(['--once' => true]));

        self::assertSame(42, $api->sent()[0][0] ?? null);
        self::assertCount(1, $api->sent());
        self::assertSame([0, 12], $api->offsets());
    }

    #[TestDox('bot:poll не крутится вечно с неверным токеном')]
    public function testPollStopsOnRefusal(): void
    {
        $tester = self::poll(new RecordingBotApi(failure: BotApiException::refused('getUpdates', 401, 'Unauthorized')));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Unauthorized', $tester->getDisplay());
    }

    public function testWebhookIsSet(): void
    {
        $api = new RecordingBotApi();
        $tester = new CommandTester(new BotWebhookCommand($api, 'https://poka.test/', self::SECRET));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(['https://poka.test/telegram/webhook', self::SECRET], $api->webhook());
        self::assertStringNotContainsString(self::SECRET, $tester->getDisplay());
    }

    /** @return iterable<string, array{string, string}> */
    public static function badSettings(): iterable
    {
        yield 'адрес без https' => ['http://poka.test', self::SECRET];
        yield 'адрес не задан' => ['', self::SECRET];
        yield 'секрет не задан' => ['https://poka.test', ''];
        yield 'секрет с пробелом' => ['https://poka.test', 'test secret long enough'];
    }

    #[DataProvider('badSettings')]
    public function testWebhookRejectsBadSettings(string $url, string $secret): void
    {
        $api = new RecordingBotApi();

        self::assertSame(Command::FAILURE, (new CommandTester(new BotWebhookCommand($api, $url, $secret)))->execute([]));
        self::assertNull($api->webhook());
    }

    private static function poll(RecordingBotApi $api): CommandTester
    {
        // Кнопок в этих обновлениях нет: обработчику нажатий база не понадобится.
        $em = self::createStub(EntityManagerInterface::class);
        $callbacks = new CallbackHandler($api, new Recruitment($em), new OrderDialog($em, $api, new MockClock()), new PlayerInfo($em, new HistoryRepository($em->getConnection())));
        $limits = new RateLimiterFactory(['id' => 'player', 'policy' => 'no_limit'], new InMemoryStorage());
        $router = new UpdateRouter([new FallbackHandler($api)], $callbacks, $api, $limits, new NullLogger());

        return new CommandTester(new BotPollCommand($api, $router));
    }
}
