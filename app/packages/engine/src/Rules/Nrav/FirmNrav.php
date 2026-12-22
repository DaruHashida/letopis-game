<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Engine\TickContext;

/** «Твёрдо»: не бежит, не платит, сам не нападает. */
final readonly class FirmNrav implements NravBehaviour
{
    public function onSight(Band $band, TickContext $ctx): ?Intent
    {
        return null;
    }

    public function respond(Band $band, Band $attacker): Response
    {
        return Response::Fight;
    }

    public function ambushes(Band $band, Band $passer): bool
    {
        return true;
    }
}
