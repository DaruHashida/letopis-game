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
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\World\World;

/**
 * «Взять», «осадить», «держать». Держатель в городе сюда не попадает: у него свой распорядок.
 */
final readonly class CapitalStep implements StepHandler
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Siege $siege,
        private Routines $routines,
    ) {
    }

    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool
    {
        return Action::Take === $step->action && $this->routines->holdsHere($band);
    }

    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent
    {
        return match ($step->action) {
            Action::Hold => $this->routines->holds($band) ? $this->routines->toCapital($band, false, $ctx) : null,
            Action::Siege => $this->besiege($band, $ctx),
            default => $this->routines->toCapital($band, false, $ctx),
        };
    }

    /** Стоят под стенами и морят; когда защитники ослабли — идут на приступ. */
    private function besiege(Band $band, TickContext $ctx): ?Intent
    {
        $capital = $this->world->capital();
        $holderId = $capital->holderId();
        $holder = null === $holderId ? null : $ctx->game->band($holderId);
        // Держатель может уже выходить из города: в пути он стоит в его клетке.
        if (null !== $holder && !$holder->isEmpty() && $holder->pos()->equals($capital->cell()) && $band->pos()->manh($capital->cell()) <= 1
            && $band->strength() >= $this->balance->siegeStormRatio * $holder->strength() * $this->siege->wallFactor()) {
            return $this->routines->toCapital($band, true, $ctx);
        }

        return $this->routines->siege($band) ?? $this->routines->toCapital($band, false, $ctx);
    }
}
