<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Engine\TickContext;

interface NravBehaviour
{
    /** Правило 3 воеводы: что делать, видя чужих. null — нрав ничего не делает. */
    public function onSight(Band $band, TickContext $ctx): ?Intent;

    /** Ответ на нападение или требование платы, если своего намерения на этот случай нет. */
    public function respond(Band $band, Band $attacker): Response;

    /** Бьёт ли засада такого проходящего. */
    public function ambushes(Band $band, Band $passer): bool;
}
