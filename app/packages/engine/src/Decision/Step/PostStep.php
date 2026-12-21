<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;

/** Засада или застава в клетке шага: стоят до срока. */
final readonly class PostStep implements StepHandler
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
        return Action::Ambush === $step->action ? $this->routines->ambush($band, $ctx) : $this->routines->tollPost($band, $ctx);
    }
}
