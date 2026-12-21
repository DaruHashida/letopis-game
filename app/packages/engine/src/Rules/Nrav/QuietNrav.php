<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;

/** «Тихо»: уходит от того, кто сильнее в 1,1 раза, сам не нападает. */
final readonly class QuietNrav implements NravBehaviour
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
        $threat = $this->sighting->threat($band, $visible, $this->balance->quietFleeRatio);

        return null === $threat ? null : $this->sighting->flee($band, $threat, $visible, $ctx->tick);
    }

    public function respond(Band $band, Band $attacker): Response
    {
        return $attacker->strength() > $this->balance->quietFleeRatio * $band->strength() ? Response::TryFlee : Response::Nothing;
    }

    public function ambushes(Band $band, Band $passer): bool
    {
        return true;
    }
}
