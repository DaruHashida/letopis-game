<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Rules\Movement\Pathfinder;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * По трассе старой дороги к столице. Правило 06: известное гиблое место на трассе обходят.
 */
final readonly class RoadStep implements StepHandler
{
    public function __construct(
        private World $world,
        private Pathfinder $pathfinder,
    ) {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return $band->pos()->equals($this->world->capital()->cell());
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        $roads = $this->world->roads();
        $next = $roads->next($band->pos());
        $knowledge = $band->knowledge();
        if (null !== $next) {
            if (!$knowledge->isKnownDanger($next)) {
                return new MoveIntent([$next], Activity::AlongRoad);
            }
            // Столица — конец трассы, гиблой она не бывает: цикл кончится.
            while ($knowledge->isKnownDanger($next)) {
                $next = $roads->next($next) ?? $this->world->capital()->cell();
            }
            $key = $next->key();

            return $this->walk($band, static fn (int $cell): bool => $cell === $key, Activity::AlongRoad);
        }
        $terrain = $knowledge->terrains();

        return $this->walk($band, static fn (int $key): bool => Terrain::Road === ($terrain[$key] ?? null), Activity::ToRoad);
    }

    /** @param callable(int): bool $isGoal */
    private function walk(Band $band, callable $isGoal, Activity $activity): ?Intent
    {
        $found = $this->pathfinder->find($band->knowledge(), $band->pos(), $isGoal);

        return null === $found ? null : new MoveIntent($found['path'], $activity);
    }
}
