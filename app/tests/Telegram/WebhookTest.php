<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Entity\Player;
use App\Season\GameService;
use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

#[Group('integration')]
final class WebhookTest extends WebTestCase
{
    #[TestDox('/start через вебхук: бот отвечает в тот же чат')]
    public function testStart(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('/start', 'Ольга'));

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $api->sent());
        [$chatId, $text] = $api->sent()[0];
        self::assertSame(42, $chatId);
        self::assertStringStartsWith('Здравствуй, князь Ольга!', $text);
        self::assertStringContainsString('Пока ты спал', $text);
        self::assertStringContainsString('Набор в сезон ещё не открыт', $text);
        self::assertSame(1, self::em()->getRepository(Player::class)->count(['tgUserId' => 42]));
    }

    #[TestDox('/join Имя в открытый набор: князь записан, /start зовёт записаться')]
    public function testJoin(): void
    {
        [$client, $api] = self::bot();
        $game = self::getContainer()->get(GameService::class);
        self::assertInstanceOf(GameService::class, $game);
        $game->open(46, 6);

        self::post($client, self::update('/start'));
        self::post($client, self::update('/join всеволод'));

        self::assertStringContainsString('/join Всеволод', $api->sent()[0][1] ?? '');
        self::assertStringStartsWith('Князь Всеволод записан', $api->sent()[1][1] ?? '');
    }

    #[TestDox('/help и /rules — справка и правила')]
    public function testHelpAndRules(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('/help'));
        self::post($client, self::update('/rules'));

        self::assertStringContainsString('/наказ лес у Березника', $api->sent()[0][1] ?? '');
        self::assertStringContainsString('Что можно делать и где', $api->sent()[1][1] ?? '');
    }

    #[TestDox('Больше 30 сообщений в минуту от одного игрока — лишние не разбираются')]
    public function testPlayerRateLimit(): void
    {
        [$client, $api] = self::bot();

        for ($i = 0; $i < 31; ++$i) {
            self::post($client, self::update('/help'));
        }

        self::assertCount(30, $api->sent());
    }

    #[TestDox('Кнопка «Записаться в сезон» под приветствием: бот спрашивает имя князя')]
    public function testJoinButton(): void
    {
        [$client, $api] = self::bot();
        $game = self::getContainer()->get(GameService::class);
        self::assertInstanceOf(GameService::class, $game);
        $game->open(46, 6);

        self::post($client, self::update('/start'));
        $button = $api->lastKeyboard()?->rows[0][0] ?? ['', ''];
        self::post($client, json_encode(['update_id' => 2, 'callback_query' => [
            'id' => 'cb1', 'from' => ['id' => 42], 'message' => ['message_id' => 1, 'chat' => ['id' => 42]], 'data' => $button[1],
        ]], \JSON_THROW_ON_ERROR));

        self::assertSame('Записаться в сезон', $button[0]);
        self::assertSame([['cb1', '']], $api->answered());
        self::assertStringStartsWith('Как зовут твоего князя?', $api->sent()[1][1] ?? '');
    }

    public function testUnknownTextGetsHint(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('что тут делать?'));

        self::assertStringContainsString('/start', $api->sent()[0][1] ?? '');
        self::assertCount(1, $api->sent());
    }

    public function testBotKeepsSilentInGroups(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('разговор не с ботом', chatType: 'group'));

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $api->sent());
    }

    #[TestDox('Без верного секрета вебхук закрыт')]
    public function testWrongSecret(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('/start'), 'чужой');
        self::assertResponseStatusCodeSame(403);
        self::post($client, self::update('/start'), null);
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $api->sent());
    }

    public function testBrokenJson(): void
    {
        [$client] = self::bot();

        self::post($client, '{"message":');

        self::assertResponseStatusCodeSame(400);
    }

    public function testOtherUpdatesAreIgnored(): void
    {
        [$client, $api] = self::bot();

        self::post($client, '{"update_id": 1, "edited_message": {"text": "/start"}}');
        self::assertResponseStatusCodeSame(204);
        self::post($client, '{"update_id": 2, "message": {"chat": {"id": 42}, "photo": []}}');
        self::assertResponseStatusCodeSame(204);

        self::assertSame([], $api->sent());
    }

    #[TestDox('Telegram не принял ответ — вебхук всё равно 204, иначе обновление придёт снова')]
    public function testTelegramFailure(): void
    {
        [$client] = self::bot(new RecordingBotApi(failure: BotApiException::refused('sendMessage', 403, 'bot was blocked')));

        self::post($client, self::update('/start'));

        self::assertResponseStatusCodeSame(204);
    }

    /** @return array{KernelBrowser, RecordingBotApi} */
    private static function bot(RecordingBotApi $api = new RecordingBotApi()): array
    {
        $client = self::createClient();
        $client->disableReboot();
        self::em()->getConnection()->executeStatement('TRUNCATE game, player RESTART IDENTITY CASCADE');
        $limits = self::getContainer()->get('limiter.player_commands');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limits);
        $limits->create('42')->reset();
        self::getContainer()->set(BotApi::class, $api);

        return [$client, $api];
    }

    private static function update(string $text, string $name = '', string $chatType = 'private'): string
    {
        return json_encode([
            'update_id' => 1,
            'message' => ['chat' => ['id' => 42, 'type' => $chatType], 'from' => ['id' => 42, 'first_name' => $name], 'text' => $text],
        ], \JSON_THROW_ON_ERROR);
    }

    private static function post(KernelBrowser $client, string $body, ?string $secret = 'test-secret'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $secret) {
            $server['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] = $secret;
        }
        $client->request('POST', '/telegram/webhook', server: $server, content: $body);
    }

    private static function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        return $em instanceof EntityManagerInterface ? $em : throw new \LogicException('Нет EntityManager.');
    }
}
