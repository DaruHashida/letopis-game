<?php

declare(strict_types=1);

namespace App\Telegram;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Пишет в журнал каждую попытку отправки и каждый отказ Telegram. Ближе всех к клиенту: видна каждая попытка.
 */
#[AsDecorator(BotApi::class, priority: 30)]
#[WithMonologChannel('telegram')]
final readonly class LoggingBotApi implements BotApi
{
    public function __construct(
        #[AutowireDecorated]
        private BotApi $inner,
        private LoggerInterface $logger,
    ) {
    }

    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int
    {
        return $this->logged('sendMessage', $chatId, fn (): int => $this->inner->sendMessage($chatId, $text, $keyboard));
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void
    {
        $this->logged('editMessageText', $chatId, fn () => $this->inner->editMessageText($chatId, $messageId, $text, $keyboard));
    }

    public function answerCallbackQuery(string $callbackId, string $text = ''): void
    {
        $this->inner->answerCallbackQuery($callbackId, $text);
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
    private function logged(string $method, int $chatId, \Closure $call): mixed
    {
        try {
            $result = $call();
            $this->logger->info('Telegram {method}: чат {chat}.', ['method' => $method, 'chat' => $chatId]);

            return $result;
        } catch (BotApiException $e) {
            $this->logger->warning('Telegram {method}: чат {chat}, отказ: {reason}', ['method' => $method, 'chat' => $chatId, 'reason' => $e->getMessage()]);

            throw $e;
        }
    }
}
