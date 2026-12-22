<?php

declare(strict_types=1);

namespace App\Outbox;

use App\Entity\OutboxMessage;
use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use App\Telegram\Keyboard;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Отправляет строку outbox один раз: отправленную или отвергнутую насовсем пропускает.
 * Временный отказ уходит наверх — повторит очередь, после пяти неудач письмо ляжет в failed.
 */
#[AsMessageHandler]
final readonly class SendTelegramHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private BotApi $botApi,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SendTelegram $message): void
    {
        $row = $this->em->find(OutboxMessage::class, $message->outboxId);
        if (null === $row || !$row->isNew()) {
            return;
        }
        $row->attempt();
        try {
            $keyboard = $row->keyboard();
            $this->botApi->sendMessage($row->chatId(), $row->text(), null === $keyboard ? null : Keyboard::fromArray($keyboard));
            $row->sent();
        } catch (BotApiException $e) {
            if ($e->isTemporary()) {
                $this->em->flush();

                throw $e;
            }
            $row->failed();
            $this->logger->warning('Сообщение {id} не доставить: {reason}', ['id' => $message->outboxId, 'reason' => $e->getMessage()]);
        }
        $this->em->flush();
    }
}
