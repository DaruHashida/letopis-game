<?php

declare(strict_types=1);

namespace App\Telegram;

/**
 * Telegram отказал или не ответил. В тексте нет адреса запроса: в нём токен бота.
 */
final class BotApiException extends \RuntimeException
{
    private const TOO_MANY_REQUESTS = 429;

    /** @param int $retryAfter сколько секунд Telegram велел подождать перед новой попыткой (при 429) */
    private function __construct(string $message, int $code = 0, public readonly int $retryAfter = 0)
    {
        parent::__construct($message, $code);
    }

    public static function refused(string $method, int $code, string $description, int $retryAfter = 0): self
    {
        return new self(\sprintf('Telegram отказал в %s: %d %s', $method, $code, $description), $code, $retryAfter);
    }

    public static function unreachable(string $method): self
    {
        return new self(\sprintf('Telegram не ответил на %s.', $method));
    }

    public function isTooManyRequests(): bool
    {
        return self::TOO_MANY_REQUESTS === $this->code;
    }

    /** Текст и кнопки уже такие: Telegram отвечает 400 «message is not modified». */
    public function isNotModified(): bool
    {
        return 400 === $this->code && str_contains($this->getMessage(), 'message is not modified');
    }

    public function isTemporary(): bool
    {
        return $this->code < 400 || $this->code >= 500 || self::TOO_MANY_REQUESTS === $this->code;
    }
}
