<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

/**
 * Обидчик, которого дружина обходит стороной.
 */
final readonly class Grudge
{
    public function __construct(
        public int $bandId,
        public int $sinceTick,
    ) {
    }
}
