<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\NoHire;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Rules\Economy\Hiring;
use Poka\Engine\World\World;

/** «Нанять N» и «продать и нанять N»: сначала продают все меха, потом нанимают по одному за тик. */
final readonly class HireStep implements StepHandler
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Hiring $hiring,
        private Routines $routines,
        private EventLog $events,
        private bool $sellFirst,
    ) {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        if ($this->sellFirst && $band->furs() >= 1) {
            return false;
        }

        return $plan->hired() >= $step->count
            || $band->size() >= $this->balance->maxPeople
            || $band->freeSilver($this->balance) < $this->hiring->silverNeeded($band);
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        $village = $this->world->villageAt($band->pos());
        if ($this->sellFirst && null === $village) {
            return null;
        }
        if ($this->sellFirst && $band->furs() >= 1) {
            return new StayIntent(Activity::Selling);
        }
        if (null !== $village && $village->hiredToday() >= $this->balance->hirePerVillageDay) {
            $day = intdiv($ctx->tick, $this->balance->ticksPerDay);
            if ($band->noteOnce('no_hire', $day.':'.$village->cell()->key())) {
                $this->events->record(new NoHire($ctx->tick, $band->id(), $village->cell()));
            }

            return null;
        }

        return $this->routines->hire($band);
    }
}
