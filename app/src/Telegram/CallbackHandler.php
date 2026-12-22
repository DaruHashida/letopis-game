<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Order\Dialog\OrderDialog;
use App\Recruitment\Recruitment;
use App\Season\PlayerInfo;

/** Нажатия кнопок: «Записаться» под приветствием, «Наказ», «Карта», «Летопись» под донесением, остальное — диалог наказа. */
final readonly class CallbackHandler
{
    public const JOIN = 'join';
    public const REPORT_BUTTONS = [[['Наказ', 'nakaz'], ['Карта', 'map'], ['Летопись', 'chronicle']]];

    public function __construct(
        private BotApi $botApi,
        private Recruitment $recruitment,
        private OrderDialog $dialog,
        private PlayerInfo $info,
    ) {
    }

    public function handle(CallbackQuery $query): void
    {
        $player = $this->recruitment->player($query->userId, $query->chatId, $query->senderName);
        if (\in_array($query->data, [self::JOIN, 'nakaz', 'map', 'chronicle'], true)) {
            $this->botApi->answerCallbackQuery($query->id);
        }
        match ($query->data) {
            self::JOIN => $this->botApi->sendMessage($query->chatId, $this->recruitment->join($player, '')),
            'nakaz' => $this->dialog->open($player),
            'map' => $this->botApi->sendMessage($query->chatId, $this->info->map($player)),
            'chronicle' => $this->botApi->sendMessage($query->chatId, $this->info->chronicle($player)),
            default => $this->dialog->press($player, $query->messageId, $query->id, $query->data),
        };
    }
}
