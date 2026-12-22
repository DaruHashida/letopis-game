<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Engine\Game;

/**
 * Что было в сезоне к часу выпуска: журнал событий и журнал тиков.
 */
final class History
{
    /** @var list<int> тики событий, по возрастанию: для поиска отрезка */
    private array $ticks;

    /** @var array<int, list<Entry>> id дружины → события, что её касаются */
    private array $byBand = [];

    /** @var array<int, array<int, BandTrace>> id дружины → тик → строка журнала */
    private array $trace = [];

    /**
     * @param list<Entry>     $entries по тикам
     * @param list<BandTrace> $trace   по тикам
     */
    public function __construct(private readonly array $entries, array $trace)
    {
        $this->ticks = array_map(static fn (Entry $entry): int => $entry->tick, $entries);
        foreach ($entries as $entry) {
            foreach ($entry->bands() as $id) {
                $this->byBand[$id][] = $entry;
            }
        }
        foreach ($trace as $row) {
            $this->trace[$row->bandId][$row->tick] = $row;
        }
    }

    /**
     * История к часу выпуска $tick: события прошедших тиков и, если на этот час назначено объявление о столице, —
     * и оно: его тик ещё не прошёл, а в выпуск оно идёт своего часа (правило 20).
     *
     * @param list<Entry>     $entries события тиков до $tick
     * @param list<BandTrace> $trace   журнал тиков до $tick
     */
    public static function forRelease(Game $game, int $tick, array $entries, array $trace): self
    {
        $capital = $game->world()->capital();
        if ($tick === $capital->announceAt()) {
            $entries[] = new Entry($tick, 'announce', ['band' => $capital->foundBy()]);
        }

        return new self($entries, $trace);
    }

    /** @return list<Entry> */
    public function entries(): array
    {
        return $this->entries;
    }

    /** @return list<Entry> события с тика $from до $to, не включая его */
    public function between(int $from, int $to): array
    {
        $lo = $this->lowerBound($from);

        return \array_slice($this->entries, $lo, $this->lowerBound($to) - $lo);
    }

    /** @return list<Entry> */
    public function ofBand(int $bandId): array
    {
        return $this->byBand[$bandId] ?? [];
    }

    /** Дружина к началу тика $tick — строка конца прошлого тика; раньше начала журнала — первая строка. */
    public function at(int $bandId, int $tick): BandTrace
    {
        $rows = $this->trace[$bandId] ?? [];
        if ([] === $rows) {
            throw new \OutOfRangeException(\sprintf('Нет журнала дружины %d.', $bandId));
        }

        return $rows[min(array_key_last($rows), max(array_key_first($rows), $tick - 1))];
    }

    /** @return list<BandTrace> строки тиков с $from до $to, не включая его */
    public function rows(int $bandId, int $from, int $to): array
    {
        $rows = [];
        foreach ($this->trace[$bandId] ?? [] as $tick => $row) {
            if ($tick >= $from && $tick < $to) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function lowerBound(int $tick): int
    {
        $lo = 0;
        $hi = \count($this->ticks);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($this->ticks[$mid] < $tick) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }

        return $lo;
    }
}
