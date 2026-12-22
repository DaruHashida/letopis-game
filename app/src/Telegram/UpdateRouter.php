<?php

declare(strict_types=1);

namespace App\Telegram;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final readonly class UpdateRouter
{
    /** @param iterable<UpdateHandler> $handlers */
    public function __construct(
        #[AutowireIterator(UpdateHandler::class)]
        private iterable $handlers,
        private CallbackHandler $callbacks,
        private BotApi $botApi,
        #[Autowire(service: 'limiter.player_commands')]
        private RateLimiterFactoryInterface $limits,
        private LoggerInterface $logger,
    ) {
    }

    /** @param array<array-key, mixed> $update */
    public function route(array $update): void
    {
        $message = IncomingMessage::fromUpdate($update);
        $callback = CallbackQuery::fromUpdate($update);

        try {
            $userId = $callback->userId ?? $message?->userId;
            if (null !== $userId && !$this->limits->create((string) $userId)->consume()->isAccepted()) {
                if (null !== $callback) {
                    $this->botApi->answerCallbackQuery($callback->id, 'Не так часто: воевода не поспевает');
                }

                return;
            }
            if (null !== $callback) {
                $this->callbacks->handle($callback);

                return;
            }
            if (null === $message) {
                return;
            }
            foreach ($this->handlers as $handler) {
                if ($handler->handle($message)) {
                    return;
                }
            }
        } catch (BotApiException $failure) {
            // Пускать ошибку дальше нельзя: Telegram будет слать то же обновление снова и снова.
            $this->logger->error('Не удалось ответить на сообщение: {reason}', ['reason' => $failure->getMessage()]);
        }
    }
}
