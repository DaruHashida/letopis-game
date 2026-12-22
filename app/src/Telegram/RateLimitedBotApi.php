<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Лимиты Telegram (НФТ-07): не больше 30 сообщений в секунду всего, одного в секунду в чат и 20 в минуту в канал.
 * Сообщение сверх лимита ждёт своей очереди, а не теряется.
 */
#[AsDecorator(BotApi::class, priority: 10)]
final readonly class RateLimitedBotApi implements BotApi
{
    public function __construct(
        #[AutowireDecorated]
        private BotApi $inner,
        #[Autowire(service: 'limiter.telegram_global')]
        private RateLimiterFactoryInterface $global,
        #[Autowire(service: 'limiter.telegram_chat')]
        private RateLimiterFactoryInterface $chat,
        #[Autowire(service: 'limiter.telegram_channel')]
        private RateLimiterFactoryInterface $channel,
    ) {
    }

    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int
    {
        $this->wait($chatId);

        return $this->inner->sendMessage($chatId, $text, $keyboard);
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void
    {
        $this->wait($chatId);
        $this->inner->editMessageText($chatId, $messageId, $text, $keyboard);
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

    private function wait(int $chatId): void
    {
        // У каналов и групп номер чата отрицательный, у людей — положительный.
        $perChat = $chatId < 0 ? $this->channel : $this->chat;
        $perChat->create((string) $chatId)->reserve()->wait();
        $this->global->create('all')->reserve()->wait();
    }
}
