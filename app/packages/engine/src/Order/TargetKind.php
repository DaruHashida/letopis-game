<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/** Куда идёт шаг наказа. */
enum TargetKind: string
{
    case Place = 'место';
    case Here = 'здесь';
    case Capital = 'столица';
    case Side = 'сторона';
    case Road = 'дорога';
}
