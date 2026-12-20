<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

final class Village
{
    private float $soldToday = 0.0;
    private float $soldYesterday = 0.0;
    private int $hiredToday = 0;

    public function __construct(
        private readonly Cell $cell,
        private readonly string $name,
        private readonly bool $market,
    ) {
    }

    public function cell(): Cell
    {
        return $this->cell;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** Торговое село: скупщики дают за меха полную цену. */
    public function isMarket(): bool
    {
        return $this->market;
    }

    public function soldToday(): float
    {
        return $this->soldToday;
    }

    public function soldYesterday(): float
    {
        return $this->soldYesterday;
    }

    public function hiredToday(): int
    {
        return $this->hiredToday;
    }

    public function recordSale(float $furs): void
    {
        $this->soldToday += $furs;
    }

    public function recordHire(): void
    {
        ++$this->hiredToday;
    }

    /** 21:00: торг и наём начинаются заново. */
    public function closeDay(): void
    {
        $this->soldYesterday = $this->soldToday;
        $this->soldToday = 0.0;
        $this->hiredToday = 0;
    }
}
