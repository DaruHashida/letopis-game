<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

/**
 * Приметы, которые дружина запомнила в клетке.
 */
final readonly class CellSigns
{
    public function __construct(
        public bool $dangerNear,
        public bool $stones,
        public bool $smoke,
    ) {
    }
}
