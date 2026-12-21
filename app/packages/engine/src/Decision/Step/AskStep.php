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

final readonly class AskStep implements StepHandler
{
    public function __construct(private Routines $routines)
    {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return null === $target || $band->knowledge()->heardWords($target) || $band->knowledge()->capitalKnown();
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        return $this->routines->ask($band);
    }
}
