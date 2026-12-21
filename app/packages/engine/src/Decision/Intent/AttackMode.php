<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Intent;

enum AttackMode: string
{
    case Plain = 'attack';
    case Ambush = 'ambush';
    case Storm = 'storm';
    case Sortie = 'sortie';
}
