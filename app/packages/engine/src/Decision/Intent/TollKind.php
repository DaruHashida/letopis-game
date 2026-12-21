<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Intent;

enum TollKind: string
{
    case Mzda = 'мзда';
    case Duty = 'пошлина';
}
