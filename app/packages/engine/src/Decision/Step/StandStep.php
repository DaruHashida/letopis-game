<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;

/** «Ждать» и «отдых»: стоят до срока, на отдыхе — лагерем. */
final readonly class StandStep implements StepHandler
{
    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return false;
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): Intent
    {
        return new StayIntent(Action::Rest === $step->action ? Activity::Camping : Activity::Waiting);
    }
}
