<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Ответ 429 «слишком часто» — ждёт, сколько велел Telegram, и пробует снова. Прочие отказы — дальше: их повторит очередь.
 */
#[AsDecorator(BotApi::class, priority: 20)]
final readonly class RetryingBotApi implements BotApi
{
    private const ATTEMPTS = 3;

    public function __construct(
        #[AutowireDecorated]
        private BotApi $inner,
        private ClockInterface $clock = new Clock(),
    ) {
    }

    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int
    {
        return $this->retried(fn (): int => $this->inner->sendMessage($chatId, $text, $keyboard));
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void
    {
        $this->retried(fn () => $this->inner->editMessageText($chatId, $messageId, $text, $keyboard));
    }

    public function answerCallbackQuery(string $callbackId, string $text = ''): void
    {
        $this->retried(fn () => $this->inner->answerCallbackQuery($callbackId, $text));
    }

    public function getUpdates(int $offset, int $timeout): array
    {
        return $this->inner->getUpdates($offset, $timeout);
    }

    public function setWebhook(string $url, string $secret): void
    {
        $this->inner->setWebhook($url, $secret);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    private function retried(\Closure $call): mixed
    {
        for ($attempt = 1;; ++$attempt) {
            try {
                return $call();
            } catch (BotApiException $e) {
                if (!$e->isTooManyRequests() || $attempt >= self::ATTEMPTS) {
                    throw $e;
                }
                $this->clock->sleep(max(1, $e->retryAfter));
            }
        }
    }
}
