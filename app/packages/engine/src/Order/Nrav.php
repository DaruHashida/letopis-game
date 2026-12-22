<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/**
 * Нрав: что дружина делает сама, видя чужих, и как ходит.
 */
enum Nrav: string
{
    case Quiet = 'тихо';
    case Firm = 'твёрдо';
    case Bold = 'лихо';

    public function gait(): Gait
    {
        return self::Quiet === $this ? Gait::Stealth : Gait::Normal;
    }
}
