<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;

/** Промышлять или бить крупного зверя, пока мешки не полны. */
final readonly class HuntStep implements StepHandler
{
    public function __construct(
        private Balance $balance,
        private Routines $routines,
    ) {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return $band->furs() >= $this->balance->huntDoneShare * $band->capacity($this->balance);
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        return $this->routines->hunt($band, Action::BigGame === $step->action, $ctx->tick);
    }
}
