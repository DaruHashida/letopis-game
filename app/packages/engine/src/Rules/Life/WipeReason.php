<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Life;

enum WipeReason: string
{
    case Beaten = 'разбита';
    case FellApart = 'распалась';
    case DiedOut = 'вымерла';
}
