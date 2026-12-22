<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Recruitment\Recruitment;
use App\Season\PlayerInfo;

/** /report, /map, /season, /rules, /help. */
final readonly class InfoCommandHandler implements UpdateHandler
{
    public function __construct(
        private BotApi $botApi,
        private Recruitment $recruitment,
        private PlayerInfo $info,
    ) {
    }

    public function handle(IncomingMessage $message): bool
    {
        $command = $message->command();
        if (!\in_array($command, ['report', 'map', 'season', 'rules', 'help'], true) || !$message->isPrivate || null === $message->userId) {
            return false;
        }
        $player = $this->recruitment->player($message->userId, $message->chatId, $message->senderName);
        $this->botApi->sendMessage($message->chatId, match ($command) {
            'report' => $this->info->report($player),
            'map' => $this->info->map($player),
            'season' => $this->info->season($player),
            'rules' => PlayerInfo::RULES,
            'help' => PlayerInfo::HELP,
        });

        return true;
    }
}
