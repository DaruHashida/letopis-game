<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Recruitment\Recruitment;

/** /join Имя — запись в ближайший сезон. */
final readonly class JoinCommandHandler implements UpdateHandler
{
    public function __construct(
        private BotApi $botApi,
        private Recruitment $recruitment,
    ) {
    }

    public function handle(IncomingMessage $message): bool
    {
        if ('join' !== $message->command() || !$message->isPrivate || null === $message->userId) {
            return false;
        }
        $player = $this->recruitment->player($message->userId, $message->chatId, $message->senderName);
        $this->botApi->sendMessage($message->chatId, $this->recruitment->join($player, $message->argument()));

        return true;
    }
}
