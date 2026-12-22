<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Order\Dialog\OrderDialog;
use App\Recruitment\Recruitment;

/** Нажатия кнопок: «Записаться» под приветствием, остальное — диалог наказа. */
final readonly class CallbackHandler
{
    public const JOIN = 'join';

    public function __construct(
        private BotApi $botApi,
        private Recruitment $recruitment,
        private OrderDialog $dialog,
    ) {
    }

    public function handle(CallbackQuery $query): void
    {
        $player = $this->recruitment->player($query->userId, $query->chatId, $query->senderName);
        if (self::JOIN === $query->data) {
            $this->botApi->answerCallbackQuery($query->id);
            $this->botApi->sendMessage($query->chatId, $this->recruitment->join($player, ''));

            return;
        }
        $this->dialog->press($player, $query->messageId, $query->id, $query->data);
    }
}
