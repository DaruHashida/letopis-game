<?php

declare(strict_types=1);

namespace App\Telegram;

interface BotApi
{
    /** @throws BotApiException */
    public function sendMessage(int $chatId, string $text): void;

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
