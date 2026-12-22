<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;

/**
 * Событие журнала, как летопись его читает: тик, тип и данные — те же, что движок пишет в журнал.
 */
final readonly class Entry
{
    /** Ключи данных, где стоят id дружин: по ним событие попадает в историю каждой из них. */
    private const BAND_KEYS = ['band', 'att', 'dfn', 'frm', 'to', 'owner', 'from', 'other'];

    /** @param array<string, mixed> $data */
    public function __construct(
        public int $tick,
        public string $type,
        public array $data,
    ) {
    }

    public static function of(GameEvent $event): self
    {
        return new self($event->tick(), $event->type()->value, $event->payload());
    }

    /** @return list<int> дружины, которых событие касается */
    public function bands(): array
    {
        $ids = [];
        foreach (self::BAND_KEYS as $key) {
            $id = $this->data[$key] ?? null;
            if (\is_int($id) && !\in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function int(string $key): int
    {
        $value = $this->data[$key] ?? null;

        return \is_int($value) ? $value : throw new \UnexpectedValueException(\sprintf('В событии %s нет числа %s.', $this->type, $key));
    }

    public function band(string $key = 'band'): ?int
    {
        $value = $this->data[$key] ?? null;

        return \is_int($value) ? $value : null;
    }

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;

        return \is_string($value) ? $value : throw new \UnexpectedValueException(\sprintf('В событии %s нет строки %s.', $this->type, $key));
    }

    public function number(string $key): int|float
    {
        $value = $this->data[$key] ?? null;

        return \is_int($value) || \is_float($value) ? $value : throw new \UnexpectedValueException(\sprintf('В событии %s нет числа %s.', $this->type, $key));
    }

    public function flag(string $key): bool
    {
        return (bool) ($this->data[$key] ?? false);
    }

    /** @return list<string> */
    public function names(string $key = 'names'): array
    {
        $names = $this->data[$key] ?? [];

        return \is_array($names) ? array_values(array_map(strval(...), $names)) : [];
    }

    public function cell(string $key = 'cell'): Cell
    {
        return self::toCell($this->data[$key] ?? null) ?? throw new \UnexpectedValueException(\sprintf('В событии %s нет клетки %s.', $this->type, $key));
    }

    /** @return list<Cell> */
    public function cells(string $key): array
    {
        $cells = [];
        foreach ((array) ($this->data[$key] ?? []) as $raw) {
            $cells[] = self::toCell($raw) ?? throw new \UnexpectedValueException(\sprintf('В событии %s не клетка в %s.', $this->type, $key));
        }

        return $cells;
    }

    /** @return list<string> кто погиб у дружины в бою */
    public function fallen(int $bandId): array
    {
        $fallen = $this->data['fallen'] ?? [];

        return \is_array($fallen) && \is_array($fallen[$bandId] ?? null) ? array_values(array_map(strval(...), $fallen[$bandId])) : [];
    }

    /** @return array<int, list<string>> id дружины → павшие */
    public function allFallen(): array
    {
        $all = [];
        foreach ((array) ($this->data['fallen'] ?? []) as $id => $names) {
            $all[(int) $id] = array_values(array_map(strval(...), (array) $names));
        }

        return $all;
    }

    private static function toCell(mixed $raw): ?Cell
    {
        return \is_array($raw) && \is_int($raw[0] ?? null) && \is_int($raw[1] ?? null) ? new Cell($raw[0], $raw[1]) : null;
    }
}
