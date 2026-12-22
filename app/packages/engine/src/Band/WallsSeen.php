<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

/**
 * Какую силу защитников дружина видела за стенами и когда.
 */
final readonly class WallsSeen
{
    public function __construct(
        public int $tick,
        public float $need,
    ) {
    }
}
