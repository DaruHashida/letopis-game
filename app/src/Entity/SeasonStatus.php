<?php

declare(strict_types=1);

namespace App\Entity;

enum SeasonStatus: string
{
    case Recruiting = 'recruiting';
    case Running = 'running';
    case Finished = 'finished';
}
