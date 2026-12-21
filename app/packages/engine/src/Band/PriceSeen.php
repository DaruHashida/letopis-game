<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

final readonly class PriceSeen
{
    public function __construct(
        public int $tick,
        public float $price,
    ) {
    }
}
