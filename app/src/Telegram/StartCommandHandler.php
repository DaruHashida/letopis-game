<?php

declare(strict_types=1);

namespace App\Telegram;

final readonly class StartCommandHandler implements UpdateHandler
{
    private const TEXT = <<<'TEXT'
        Это «Пока ты спал» — летопись тёмной земли, где дружины ищут забытую столицу.

        Раз в сутки, до 21:00, ты отдаёшь дружине наказ. Что случилось, пока ты спал, расскажут донесения воеводы и общая летопись.

        Набор в сезон ещё не открыт: дружины только собираются.
        TEXT;

    public function __construct(private BotApi $botApi)
    {
    }

    public function handle(IncomingMessage $message): bool
    {
        if ('start' !== $message->command()) {
            return false;
        }
        $greeting = '' === $message->senderName ? 'Здравствуй, князь!' : \sprintf('Здравствуй, князь %s!', $message->senderName);
        $this->botApi->sendMessage($message->chatId, $greeting."\n\n".self::TEXT);

        return true;
    }
}
