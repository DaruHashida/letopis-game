<?php

declare(strict_types=1);

namespace App\Entity;

enum SimulationStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
}
