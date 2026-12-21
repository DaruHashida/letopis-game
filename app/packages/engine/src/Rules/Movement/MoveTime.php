<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Movement;

use Poka\Engine\Order\Gait;
use Poka\Engine\World\Terrain;

final class MoveTime
{
    /**
     * Обычное время → скрытное, × 1,15. Таблицей, а не счётом: 30 × 1,15 = 34,4999…, и PHP до 8.4 округляет его до 35.
     */
    private const STEALTH = [6 => 7, 9 => 10, 15 => 17, 30 => 34];

    /** Сколько тиков идти в клетку этой местности. */
    public static function into(Terrain $terrain, Gait $gait): int
    {
        $base = $terrain->baseMoveTime();

        return Gait::Stealth === $gait ? self::STEALTH[$base] : $base;
    }
}
