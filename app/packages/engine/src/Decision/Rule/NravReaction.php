<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Rule;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Rules\Nrav\NravBehaviours;

/** 3. Нрав, когда видны чужие. Держатель не бежит. */
final readonly class NravReaction implements DecisionRule
{
    public function __construct(
        private Routines $routines,
        private NravBehaviours $nravs,
    ) {
    }

    public function decide(Band $band, TickContext $ctx): ?Intent
    {
        return $this->routines->holdsHere($band) ? null : $this->nravs->of($band->nrav())->onSight($band, $ctx);
    }

    public function motive(): Motive
    {
        return Motive::Nrav;
    }
}
