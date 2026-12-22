<?php

declare(strict_types=1);

namespace App\Telegram;

/**
 * Кнопки под сообщением: ряды по кнопке-двум, у каждой — подпись и короткий код для ответа (до 64 байт).
 */
final readonly class Keyboard
{
    private const MAX_DATA_BYTES = 64;

    /** @param list<list<array{string, string}>> $rows подпись и код */
    public function __construct(public array $rows)
    {
        foreach ($rows as $row) {
            foreach ($row as [, $data]) {
                if (\strlen($data) > self::MAX_DATA_BYTES) {
                    throw new \InvalidArgumentException("Код кнопки длиннее 64 байт: {$data}");
                }
            }
        }
    }

    /** @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>} */
    public function toArray(): array
    {
        return ['inline_keyboard' => array_map(
            static fn (array $row): array => array_map(static fn (array $button): array => ['text' => $button[0], 'callback_data' => $button[1]], $row),
            $this->rows,
        )];
    }

    /** @param array<mixed> $data из toArray(), как его хранит очередь отправки */
    public static function fromArray(array $data): self
    {
        $rows = [];
        foreach ((array) ($data['inline_keyboard'] ?? []) as $row) {
            $buttons = [];
            foreach ((array) $row as $button) {
                $button = (array) $button;
                $buttons[] = [(string) ($button['text'] ?? ''), (string) ($button['callback_data'] ?? '')];
            }
            $rows[] = $buttons;
        }

        return new self($rows);
    }
}
