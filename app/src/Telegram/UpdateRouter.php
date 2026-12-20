<?php

declare(strict_types=1);

namespace App\Telegram;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class UpdateRouter
{
    /** @param iterable<UpdateHandler> $handlers */
    public function __construct(
        #[AutowireIterator(UpdateHandler::class)]
        private iterable $handlers,
        private LoggerInterface $logger,
    ) {
    }

    /** @param array<array-key, mixed> $update */
    public function route(array $update): void
    {
        $message = IncomingMessage::fromUpdate($update);
        if (null === $message) {
            return;
        }

        try {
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
