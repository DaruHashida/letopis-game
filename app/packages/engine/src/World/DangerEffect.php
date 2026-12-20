<?php

declare(strict_types=1);

namespace Poka\Engine\World;

/**
 * Что делает гиблое место: удар по одному, по каждому из остальных, доля пропавших мехов, задержка.
 */
final readonly class DangerEffect
{
    public function __construct(
        public float $hitMin,
        public float $hitMax,
        public float $splashMin,
        public float $splashMax,
        public float $furShareLost = 0.0,
        public int $delayTicks = 0,
    ) {
    }
}
