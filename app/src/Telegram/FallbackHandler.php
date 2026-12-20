<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Конец цепочки: сообщение никто не разобрал. В группах молчим, чтобы не встревать в разговор.
 */
#[AsTaggedItem(priority: -100)]
final readonly class FallbackHandler implements UpdateHandler
{
    public function __construct(private BotApi $botApi)
    {
    }

    public function handle(IncomingMessage $message): bool
    {
        if ($message->isPrivate) {
            $this->botApi->sendMessage($message->chatId, 'Такого слова воевода не знает. Начни с /start.');
        }

        return true;
    }
}
