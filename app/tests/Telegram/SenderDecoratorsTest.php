<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use App\Telegram\Keyboard;
use App\Telegram\RateLimitedBotApi;
use App\Telegram\RetryingBotApi;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class SenderDecoratorsTest extends TestCase
{
    #[TestDox('429 — ждём, сколько велел Telegram, и отправляем снова')]
    public function testRetriesAfterTooManyRequests(): void
    {
        $inner = new FlakyBotApi([BotApiException::refused('sendMessage', 429, 'Too Many Requests', 3)]);
        $clock = new MockClock('2026-12-22 20:00:00');

        self::assertSame(1, (new RetryingBotApi($inner, $clock))->sendMessage(42, 'Привет'));
        self::assertSame(2, $inner->calls);
        self::assertSame('2026-12-22 20:00:03', $clock->now()->format('Y-m-d H:i:s'));
    }

    #[TestDox('Прочие отказы не повторяются здесь: их повторит очередь')]
    public function testOtherFailuresPassThrough(): void
    {
        $inner = new FlakyBotApi([BotApiException::refused('sendMessage', 403, 'bot was blocked')]);

        try {
            (new RetryingBotApi($inner, new MockClock()))->sendMessage(42, 'Привет');
            self::fail('Ждали отказа.');
        } catch (BotApiException) {
            self::assertSame(1, $inner->calls);
        }
    }

    #[TestDox('Три 429 подряд — сдаёмся и отдаём отказ дальше')]
    public function testGivesUpAfterThreeAttempts(): void
    {
        $tooMany = BotApiException::refused('sendMessage', 429, 'Too Many Requests', 1);
        $inner = new FlakyBotApi([$tooMany, $tooMany, $tooMany]);

        $this->expectException(BotApiException::class);
        try {
            (new RetryingBotApi($inner, new MockClock()))->sendMessage(42, 'Привет');
        } finally {
            self::assertSame(3, $inner->calls);
        }
    }

    #[TestDox('Второе сообщение в тот же чат ждёт секунду; в другой чат — сразу')]
    public function testOnePerSecondPerChat(): void
    {
        $storage = new InMemoryStorage();
        $limited = new RateLimitedBotApi(
            new FlakyBotApi([]),
            self::limiter('global', 30, $storage),
            self::limiter('chat', 1, $storage),
            self::limiter('channel', 20, $storage),
        );

        $started = microtime(true);
        $limited->sendMessage(42, 'раз');
        $limited->sendMessage(43, 'другому');
        self::assertLessThan(0.5, microtime(true) - $started);

        $limited->sendMessage(42, 'два');
        self::assertGreaterThan(0.5, microtime(true) - $started);
    }

    private static function limiter(string $id, int $perSecond, InMemoryStorage $storage): RateLimiterFactory
    {
        return new RateLimiterFactory(['id' => $id, 'policy' => 'token_bucket', 'limit' => $perSecond, 'rate' => ['interval' => '1 second', 'amount' => $perSecond]], $storage);
    }
}

/** Отвечает заготовленными отказами, потом отправляет. */
final class FlakyBotApi implements BotApi
{
    public int $calls = 0;

    /** @param list<BotApiException> $failures */
    public function __construct(private array $failures)
    {
    }

    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int
    {
        ++$this->calls;
        $failure = array_shift($this->failures);
        if (null !== $failure) {
            throw $failure;
        }

        return 1;
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void
    {
        $this->sendMessage($chatId, $text);
    }

    public function answerCallbackQuery(string $callbackId, string $text = ''): void
    {
    }

    public function getUpdates(int $offset, int $timeout): array
    {
        return [];
    }

    public function setWebhook(string $url, string $secret): void
    {
    }
}
