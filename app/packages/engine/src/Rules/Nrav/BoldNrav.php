<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\AttackIntent;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Decision\Intent\DemandIntent;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\TollKind;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;

/** «Лихо»: со слабых берёт мзду, на почти равных нападает, от сильнее в 1,5 раза уходит. */
final readonly class BoldNrav implements NravBehaviour
{
    public function __construct(
        private Balance $balance,
        private Sighting $sighting,
    ) {
    }

    public function onSight(Band $band, TickContext $ctx): ?Intent
    {
        $visible = $ctx->visibleTo($band);
        if ([] === $visible) {
            return null;
        }
        $threat = $this->sighting->threat($band, $visible, $this->balance->boldFleeRatio);
        if (null !== $threat) {
            return $this->sighting->flee($band, $threat, $visible, $ctx->tick);
        }
        $prey = Sighting::weakest($this->sighting->prey($band, $visible, $ctx->tick));
        if (null === $prey) {
            return null;
        }

        return $prey->strength() < $this->balance->preyRatio * $band->strength()
            ? new DemandIntent($prey->id(), TollKind::Mzda)
            : new AttackIntent($prey->id(), AttackMode::Plain);
    }

    public function respond(Band $band, Band $attacker): Response
    {
        return $attacker->strength() > $this->balance->boldFleeRatio * $band->strength() ? Response::TryFlee : Response::Nothing;
    }

    public function ambushes(Band $band, Band $passer): bool
    {
        return $passer->strength() <= $this->balance->boldFleeRatio * $band->strength();
    }
}
