<?php

declare(strict_types=1);

namespace App\Telegram;

interface BotApi
{
    /**
     * @return int номер сообщения в чате: по нему сообщение потом переписывают
     *
     * @throws BotApiException
     */
    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int;

    /** @throws BotApiException */
    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void;

    /**
     * Ответ на нажатие кнопки: без него у игрока крутятся часики.
     *
     * @throws BotApiException
     */
    public function answerCallbackQuery(string $callbackId, string $text = ''): void;

    /**
     * Долгий опрос: ждёт новых обновлений до $timeout секунд.
     *
     * @return list<array<array-key, mixed>>
     *
     * @throws BotApiException
     */
    public function getUpdates(int $offset, int $timeout): array;

    /** @throws BotApiException */
    public function setWebhook(string $url, string $secret): void;
}
