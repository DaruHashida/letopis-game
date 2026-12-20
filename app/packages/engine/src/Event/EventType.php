<?php

declare(strict_types=1);

namespace Poka\Engine\Event;

enum EventType: string
{
    case DangerHit = 'danger';
    case Deserted = 'desert';
    case Entered = 'enter';
    case Out = 'out';
    case Respawned = 'respawn';
    case Wiped = 'wiped';
}
