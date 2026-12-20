<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\BotApi;
use App\Telegram\BotApiException;

/**
 * Bot API понарошку: помнит, что просили, и отдаёт заготовленные обновления.
 */
final class RecordingBotApi implements BotApi
{
    /** @var list<array{int, string}> */
    private array $sent = [];

    /** @var list<int> */
    private array $offsets = [];

    /** @var array{string, string}|null */
    private ?array $webhook = null;

    /** @param list<array<array-key, mixed>> $updates */
    public function __construct(
        private array $updates = [],
        private readonly ?BotApiException $failure = null,
    ) {
    }

    public function sendMessage(int $chatId, string $text): void
    {
        $this->failIfAsked();
        $this->sent[] = [$chatId, $text];
    }

    public function getUpdates(int $offset, int $timeout): array
    {
        $this->failIfAsked();
        $this->offsets[] = $offset;
        $updates = $this->updates;
        $this->updates = [];

        return $updates;
    }

    public function setWebhook(string $url, string $secret): void
    {
        $this->failIfAsked();
        $this->webhook = [$url, $secret];
    }

    /** @return list<array{int, string}> */
    public function sent(): array
    {
        return $this->sent;
    }

    /** @return list<int> */
    public function offsets(): array
    {
        return $this->offsets;
    }

    /** @return array{string, string}|null */
    public function webhook(): ?array
    {
        return $this->webhook;
    }

    private function failIfAsked(): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
