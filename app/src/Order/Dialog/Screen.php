<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Telegram\Keyboard;

/** Что показать игроку: текст и кнопки (подпись, код). */
final readonly class Screen
{
    /** @param list<list<array{string, string}>> $rows */
    public function __construct(public string $text, public array $rows)
    {
    }

    /** Кнопки с номером правки черновика: нажатие из старого сообщения узнаётся по старому номеру. */
    public function keyboard(int $revision): Keyboard
    {
        return new Keyboard(array_map(
            static fn (array $row): array => array_map(static fn (array $button): array => [$button[0], $revision.':'.$button[1]], $row),
            $this->rows,
        ));
    }
}
