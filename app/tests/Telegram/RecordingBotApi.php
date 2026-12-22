<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use App\Telegram\Keyboard;

/**
 * Bot API понарошку: помнит, что просили, и отдаёт заготовленные обновления.
 */
final class RecordingBotApi implements BotApi
{
    /** @var list<array{int, string}> */
    private array $sent = [];

    /** @var list<?Keyboard> кнопки к сообщениям из sent, по порядку */
    private array $keyboards = [];

    /** @var list<array{int, int, string}> чат, номер сообщения, новый текст */
    private array $edited = [];

    /** @var list<array{string, string}> нажатие и ответ на него */
    private array $answered = [];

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

    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int
    {
        $this->failIfAsked();
        $this->sent[] = [$chatId, $text];
        $this->keyboards[] = $keyboard;

        return \count($this->sent);
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void
    {
        $this->failIfAsked();
        $this->edited[] = [$chatId, $messageId, $text];
        $this->keyboards[] = $keyboard;
    }

    public function answerCallbackQuery(string $callbackId, string $text = ''): void
    {
        $this->failIfAsked();
        $this->answered[] = [$callbackId, $text];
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

    /** @return list<array{int, int, string}> */
    public function edited(): array
    {
        return $this->edited;
    }

    /** @return list<array{string, string}> */
    public function answered(): array
    {
        return $this->answered;
    }

    /** Кнопки последнего отправленного или переписанного сообщения. */
    public function lastKeyboard(): ?Keyboard
    {
        return [] === $this->keyboards ? null : $this->keyboards[array_key_last($this->keyboards)];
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
