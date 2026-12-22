<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Order\Dialog\OrderDialog;
use App\Recruitment\Recruitment;

/** /nakaz (или /наказ) — открыть наказ кнопками. */
final readonly class NakazCommandHandler implements UpdateHandler
{
    public function __construct(
        private Recruitment $recruitment,
        private OrderDialog $dialog,
    ) {
    }

    public function handle(IncomingMessage $message): bool
    {
        if (!\in_array($message->command(), ['nakaz', 'наказ'], true) || !$message->isPrivate || null === $message->userId) {
            return false;
        }
        $this->dialog->open($this->recruitment->player($message->userId, $message->chatId, $message->senderName));

        return true;
    }
}
