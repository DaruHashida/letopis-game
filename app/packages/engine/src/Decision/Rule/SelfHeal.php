<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Rule;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;

/** 2. Раненых — лечить, если не держит столицу. */
final readonly class SelfHeal implements DecisionRule
{
    public function __construct(
        private Balance $balance,
        private Routines $routines,
    ) {
    }

    public function decide(Band $band, TickContext $ctx): ?Intent
    {
        if ($this->routines->holdsHere($band) || $band->averageHealth() >= $this->balance->selfHealHealth) {
            return null;
        }

        return $this->routines->heal($band);
    }

    public function motive(): Motive
    {
        return Motive::SelfHeal;
    }
}
