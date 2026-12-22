<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Order\Dialog\OrderDialog;
use App\Recruitment\Recruitment;

/** /nakaz (или /наказ) — открыть наказ кнопками; со строкой после команды — наказ текстом. */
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
        $player = $this->recruitment->player($message->userId, $message->chatId, $message->senderName);
        if ('' === $message->argument()) {
            $this->dialog->open($player);
        } else {
            $this->dialog->text($player, $message->argument());
        }

        return true;
    }
}
