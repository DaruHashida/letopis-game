<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/**
 * Ход дружины. Скрытный — при нраве «тихо».
 */
enum Gait
{
    case Normal;
    case Stealth;
}
