<?php

declare(strict_types=1);

namespace App\Season;

use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Random\SeededRandom;

/**
 * Сезон номер N: мир от сида 5000 + N, места ботов — по жребию от N, как в progon.py.
 * Мир и жребий — от разных сидов: иначе места связаны с картой.
 */
final class SeasonSetup
{
    private const WORLD_SEED = 5000;

    /** @return array<int, BotStyle> все места — боты */
    public static function bots(int $season): array
    {
        return SeededRandom::fromSeed($season)->shuffle(BotStyles::all());
    }

    /** @param array<int, BotStyle> $bots */
    public static function build(Balance $balance, int $season, array $bots): Game
    {
        return SeasonBuilder::build($balance, self::WORLD_SEED + $season, $bots);
    }
}
