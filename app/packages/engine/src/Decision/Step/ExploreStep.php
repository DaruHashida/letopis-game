<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;

final readonly class ExploreStep implements StepHandler
{
    public function __construct(private Routines $routines)
    {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return false;
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        $side = $step->target->side ?? throw new \LogicException('Разведка без стороны.');

        return $this->routines->explore($band, $side);
    }
}
