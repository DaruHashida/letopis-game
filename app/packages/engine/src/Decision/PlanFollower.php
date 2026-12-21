<?php

declare(strict_types=1);

namespace Poka\Engine\Decision;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Step\StepHandler;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\ShySkipped;
use Poka\Engine\Event\Type\StepChanged;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Order\StepStatus;
use Poka\Engine\Order\TargetKind;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * Идёт по шагам наказа по кругу. Правило 04, «Выполнение».
 */
final readonly class PlanFollower
{
    /** @param array<string, StepHandler> $handlers «что» шага → обработчик */
    public function __construct(
        private Balance $balance,
        private World $world,
        private Routines $routines,
        private HoldRoutine $hold,
        private array $handlers,
        private EventLog $events,
    ) {
    }

    /** null — шагам нечего делать; номер шага тогда за последним. */
    public function decide(Band $band, TickContext $ctx): ?Intent
    {
        $plan = $band->plan();
        if (null === $plan) {
            return null;
        }
        $elapsed = $ctx->tick - $plan->startTick;
        $wrapped = false;
        while (true) {
            if ($plan->isPastEnd()) {
                if ($wrapped || [] === $plan->order->steps) {
                    break;
                }
                $wrapped = true;
                $plan->restart();
                continue;
            }
            $step = $plan->step() ?? throw new \LogicException('Шаг за концом наказа.');
            $target = $this->target($band, $step, $plan);
            $handler = $this->handlers[$step->action->value];
            $done = $handler->isDone($band, $step, $target, $plan);
            if ($done || $step->deadline->hasPassed($elapsed)) {
                $this->report($band, $plan, $ctx->tick, $done ? StepStatus::Done : StepStatus::Expired);
                $plan->next();
                continue;
            }
            $intent = $this->act($band, $step, $target, $handler, $ctx);
            if (null !== $intent) {
                return $intent;
            }
            $this->report($band, $plan, $ctx->tick, StepStatus::Stuck);
            $plan->next();
        }
        $plan->finish();

        return null;
    }

    private function act(Band $band, OrderStep $step, ?Cell $target, StepHandler $handler, TickContext $ctx): ?Intent
    {
        $grudge = $this->freshGrudge($band, $ctx);
        if (null !== $grudge && null !== $target && $grudge->pos()->cheb($target) <= 1) {
            $this->shy($band, $grudge, $target, $ctx->tick);

            return null;
        }
        $intent = $this->route($band, $step, $target, $handler, $ctx);
        // Не идут прямо в руки тому, от кого только что ушли или кто только что побил. Обидчик мог появиться и сейчас:
        // держатель, уходя из голодающего города, запоминает сильнейшего из осаждающих.
        $grudge = $this->freshGrudge($band, $ctx);
        if ($intent instanceof MoveIntent && null !== $grudge && $intent->next()->cheb($grudge->pos()) <= 1) {
            $this->shy($band, $grudge, $intent->goal(), $ctx->tick);

            return null;
        }

        return $intent;
    }

    private function route(Band $band, OrderStep $step, ?Cell $target, StepHandler $handler, TickContext $ctx): ?Intent
    {
        $kind = $step->target->kind;
        if (TargetKind::Side === $kind || TargetKind::Road === $kind) {
            return $handler->act($band, $step, $target, $ctx);
        }
        if ($this->routines->holdsHere($band)) {
            return $this->hold->decide($band, $ctx);
        }
        if (TargetKind::Capital === $kind) {
            return $handler->act($band, $step, $target, $ctx);
        }
        if (null === $target) {
            return null;
        }
        // Промысел в выбитом лесу или не в лесу — в ближнем лесу, где есть зверь.
        if ($step->action->hunts() && ($band->knowledge()->isDepleted($target) || Terrain::Forest !== $this->world->terrain($target))) {
            return $handler->act($band, $step, $target, $ctx);
        }
        if (!$band->pos()->equals($target)) {
            $risk = $band->isStealthy() ? $this->balance->quietStepRiskWeight : $this->balance->stepRiskWeight;

            return $this->routines->goTo($band, $target, $risk, Activity::FollowingOrder);
        }

        return Action::Go === $step->action ? null : $handler->act($band, $step, $target, $ctx);
    }

    private function target(Band $band, OrderStep $step, PlanCursor $plan): ?Cell
    {
        return match ($step->target->kind) {
            TargetKind::Place => $step->target->cell,
            TargetKind::Here => $plan->here,
            TargetKind::Capital => $band->knowledge()->capitalKnown() ? $this->world->capital()->cell() : null,
            TargetKind::Side, TargetKind::Road => null,
        };
    }

    /** Обидчик, которого дружина ещё помнит, если он жив. */
    private function freshGrudge(Band $band, TickContext $ctx): ?Band
    {
        $grudge = $band->memory()->grudge();
        if (null === $grudge || $ctx->tick - $grudge->sinceTick > $this->balance->grudgeTicks) {
            return null;
        }
        $other = $ctx->game->band($grudge->bandId);

        return $other->isEmpty() ? null : $other;
    }

    private function shy(Band $band, Band $other, Cell $cell, int $tick): void
    {
        $grudge = $band->memory()->grudge();
        $plan = $band->plan();
        if (null !== $grudge && null !== $plan && $band->noteOnce('shy_skip', $grudge->sinceTick.':'.$plan->index())) {
            $this->events->record(new ShySkipped($tick, $band->id(), $cell, $other->id()));
        }
    }

    private function report(Band $band, PlanCursor $plan, int $tick, StepStatus $status): void
    {
        if ($plan->report($plan->index(), $status)) {
            $this->events->record(new StepChanged($tick, $band->id(), $plan->index(), $status));
        }
    }
}
