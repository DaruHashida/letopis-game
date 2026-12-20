<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;

/**
 * Что старики деревни говорят о столице: в какой она стороне и далеко ли. Слова не меняются весь сезон.
 */
final readonly class OldTimersWords
{
    public function __construct(
        public Side $side,
        public DistanceBand $distance,
    ) {
    }

    public static function about(Cell $village, Cell $capital): self
    {
        return new self(Side::between($village, $capital), DistanceBand::fromSteps($village->manh($capital)));
    }
}
