<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

/**
 * Трасса старой дороги от деревни к столице. Ни деревня-начало, ни столица в клетки не входят.
 */
final readonly class Route
{
    /** @param list<Cell> $cells по порядку от деревни */
    public function __construct(
        public Cell $from,
        public array $cells,
    ) {
    }
}
