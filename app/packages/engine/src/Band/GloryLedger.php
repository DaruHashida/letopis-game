<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

/**
 * Слава дружины: итог, разбивка по источникам и дроби, что ещё не стали целой славой.
 */
final class GloryLedger
{
    private int $total = 0;

    /** @var array<string, int> */
    private array $bySource = [];

    /** @var array<string, float> */
    private array $fractions = [];

    public function total(): int
    {
        return $this->total;
    }

    /** @return array<string, int> источник → сколько славы принёс, в порядке первого прихода */
    public function bySource(): array
    {
        return $this->bySource;
    }

    public function earn(GlorySource $source, int $glory): void
    {
        $this->total += $glory;
        $this->bySource[$source->value] = ($this->bySource[$source->value] ?? 0) + $glory;
    }

    /** Дробная слава за тик: копится, целые единицы зачисляются. */
    public function accrue(GlorySource $source, float $glory): void
    {
        $pool = $source->pool();
        $fraction = ($this->fractions[$pool] ?? 0.0) + $glory;
        while ($fraction >= 1) {
            $this->earn($source, 1);
            --$fraction;
        }
        $this->fractions[$pool] = $fraction;
    }

    /** Отдаёт часть славы победителю; разбивка по источникам не меняется. */
    public function lose(int $glory): void
    {
        $this->total -= $glory;
    }

    public function halve(): void
    {
        $this->total = intdiv($this->total, 2);
    }
}
