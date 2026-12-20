<?php

declare(strict_types=1);

namespace App\Telegram;

/**
 * Telegram отказал или не ответил. В тексте нет адреса запроса: в нём токен бота.
 */
final class BotApiException extends \RuntimeException
{
    private const TOO_MANY_REQUESTS = 429;

    public static function refused(string $method, int $code, string $description): self
    {
        return new self(\sprintf('Telegram отказал в %s: %d %s', $method, $code, $description), $code);
    }

    public static function unreachable(string $method): self
    {
        return new self(\sprintf('Telegram не ответил на %s.', $method));
    }

    public function isTemporary(): bool
    {
        return $this->code < 400 || $this->code >= 500 || self::TOO_MANY_REQUESTS === $this->code;
    }
}
