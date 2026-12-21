<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\World\World;

final readonly class SellStep implements StepHandler
{
    public function __construct(private World $world)
    {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return $band->furs() < 1;
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        return null !== $this->world->villageAt($band->pos()) && $band->furs() >= 1 ? new StayIntent(Activity::Selling) : null;
    }
}
