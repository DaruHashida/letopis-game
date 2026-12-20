<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

/**
 * Часы сезона: тик → день, час, множитель дня. Тик 0 — 21:00 первого вечера.
 */
final class Clock
{
    private const MINUTES_PER_DAY = 1440;
    private const START_MINUTE = 21 * 60;

    /** Выпуски летописи: 8:00, 14:00 и 20:00. */
    private const RELEASE_MINUTES = [480, 840, 1200];

    private readonly int $minutesPerTick;

    public function __construct(
        private readonly Balance $balance,
        private int $tick = 0,
    ) {
        $this->minutesPerTick = intdiv(self::MINUTES_PER_DAY, $balance->ticksPerDay);
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function next(): void
    {
        ++$this->tick;
    }

    /** Тик от последних 21:00: 0 — вечер, 66 — 8:00, 138 — 20:00. */
    public function tickOfDay(): int
    {
        return $this->tick % $this->balance->ticksPerDay;
    }

    /** День сменяется в полночь, поэтому первый длится три часа. */
    public function day(): int
    {
        return intdiv($this->minutesSinceFirstMidnight(), self::MINUTES_PER_DAY) + 1;
    }

    public function minuteOfDay(): int
    {
        return $this->minutesSinceFirstMidnight() % self::MINUTES_PER_DAY;
    }

    public function hour(): int
    {
        return intdiv($this->minuteOfDay(), 60);
    }

    /** Множитель дня m: на него умножается слава за победы, столицу и мыт. */
    public function dayMultiplier(): float
    {
        return 1 + ($this->day() - 1) * $this->balance->dayMultiplierStep;
    }

    public function isSeasonOver(): bool
    {
        return $this->tick >= $this->balance->seasonTicks();
    }

    /** Тик, на котором летопись объявит столицу, найденную сейчас: ближайший выпуск, строго позже. */
    public function announceTick(): int
    {
        $now = $this->minuteOfDay();
        $goal = self::RELEASE_MINUTES[0] + self::MINUTES_PER_DAY;
        foreach (self::RELEASE_MINUTES as $release) {
            if ($release > $now) {
                $goal = $release;
                break;
            }
        }

        return $this->tick + intdiv($goal - $now, $this->minutesPerTick);
    }

    private function minutesSinceFirstMidnight(): int
    {
        return self::START_MINUTE + $this->minutesPerTick * $this->tick;
    }
}
