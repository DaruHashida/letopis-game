<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Recruitment\Recruitment;

final readonly class StartCommandHandler implements UpdateHandler
{
    private const TEXT = <<<'TEXT'
        Это «Пока ты спал» — летопись тёмной земли, где дружины ищут забытую столицу.

        Раз в сутки, до 21:00, ты отдаёшь дружине наказ. Что случилось, пока ты спал, расскажут донесения воеводы и общая летопись.
        TEXT;

    public function __construct(
        private BotApi $botApi,
        private Recruitment $recruitment,
    ) {
    }

    public function handle(IncomingMessage $message): bool
    {
        if ('start' !== $message->command()) {
            return false;
        }
        if ($message->isPrivate && null !== $message->userId) {
            $this->recruitment->player($message->userId, $message->chatId, $message->senderName);
        }
        $greeting = '' === $message->senderName ? 'Здравствуй, князь!' : \sprintf('Здравствуй, князь %s!', $message->senderName);
        $open = null !== $this->recruitment->open();
        $this->botApi->sendMessage(
            $message->chatId,
            $greeting."\n\n".self::TEXT."\n\n".($open ? "Идёт набор в сезон. Назови своего князя и запишись:\n/join Всеволод" : 'Набор в сезон ещё не открыт: дружины только собираются.'),
            $open ? new Keyboard([[['Записаться в сезон', CallbackHandler::JOIN]]]) : null,
        );

        return true;
    }
}
