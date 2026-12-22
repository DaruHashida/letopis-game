<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Rule;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\HoldRoutine;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\TickContext;

/** 5. Шагам нечего делать: держатель держит город, раненые стоят лагерем, прочие стоят. */
final readonly class AfterOrder implements DecisionRule
{
    public function __construct(
        private Routines $routines,
        private HoldRoutine $hold,
    ) {
    }

    public function decide(Band $band, TickContext $ctx): Intent
    {
        if ($this->routines->holdsHere($band)) {
            return $this->hold->decide($band, $ctx);
        }

        return $this->routines->camp($band) ?? new StayIntent(Activity::Standing);
    }

    public function motive(): Motive
    {
        return Motive::AfterOrder;
    }
}
