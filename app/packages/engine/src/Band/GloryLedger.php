<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

final class GloryLedger
{
    private int $total = 0;

    public function total(): int
    {
        return $this->total;
    }

    public function add(int $glory): void
    {
        $this->total += $glory;
    }

    public function halve(): void
    {
        $this->total = intdiv($this->total, 2);
    }
}
