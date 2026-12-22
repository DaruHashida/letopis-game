<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Geometry\Cell;

/**
 * Полсуток одной дружины между выпусками: её события, её тики и рассказ, что из них складывается.
 */
final class ReportScene
{
    /** @var list<array{float, int, string}> тик, вес, строка рассказа */
    public array $story = [];

    /** Примета худого места, если о ней рассказали: по ней бывает и шутка. */
    public string $omen = '';

    /** @var array<string, int> чем были заняты → сколько тиков */
    public readonly array $kinds;

    public readonly int $id;

    /**
     * @param list<Entry>     $events события дружины с прошлого выпуска
     * @param list<BandTrace> $acts   её тики с прошлого выпуска
     */
    public function __construct(
        public readonly Chronicle $chronicle,
        public readonly Band $band,
        public readonly int $from,
        public readonly int $to,
        public readonly array $events,
        public readonly array $acts,
    ) {
        $this->id = $band->id();
        $kinds = [];
        foreach ($acts as $row) {
            $label = Chronicle::label($row);
            $kinds[$label] = ($kinds[$label] ?? 0) + 1;
        }
        $this->kinds = $kinds;
    }

    public function add(float $tick, int $weight, string $text): void
    {
        $this->story[] = [$tick, $weight, $text];
    }

    /** Сколько тиков дружина была занята этим. */
    public function spent(string $activity): int
    {
        return $this->kinds[$activity] ?? 0;
    }

    /** @return list<Entry> события этого типа о самой дружине (её ключ band) */
    public function own(string $type): array
    {
        return array_values(array_filter($this->events, fn (Entry $e): bool => $type === $e->type && $this->id === $e->band()));
    }

    public function has(string ...$types): bool
    {
        foreach ($this->events as $e) {
            if (\in_array($e->type, $types, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> тики боёв */
    public function battleTicks(): array
    {
        $ticks = [];
        foreach ($this->events as $e) {
            if ('battle' === $e->type) {
                $ticks[] = $e->tick;
            }
        }

        return $ticks;
    }

    public function place(Cell $cell, int $tick): string
    {
        return $this->chronicle->places->place($cell, $this->id, $tick);
    }

    /**
     * @param non-empty-list<string> $options
     */
    public function pick(string $key, array $options): string
    {
        return $this->chronicle->pick($key, $options);
    }
}
