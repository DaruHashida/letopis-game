<?php

declare(strict_types=1);

namespace App\Season;

use App\Chronicle\ChronicleState;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Random\SeededRandom;

/**
 * Сезон номер N: мир от сида 5000 + N, места ботов — по жребию от N, как в progon.py.
 * Мир и жребий — от разных сидов: иначе места связаны с картой. Места людей — свой жребий, от 9000 + N.
 */
final class SeasonSetup
{
    private const WORLD_SEED = 5000;
    private const SEAT_SEED = 9000;
    private const MIN_BANDS = 8;

    /** Дружин не меньше восьми; людей больше — больше и карта (правило 01). */
    public static function balance(int $players): Balance
    {
        return 0 === $players ? new Balance() : Balance::forPlayers($players);
    }

    /**
     * Места людей по жребию.
     *
     * @return list<int> номер дружины для каждого человека, в порядке записи
     */
    public static function seats(int $season, int $players): array
    {
        $seats = SeededRandom::fromSeed(self::SEAT_SEED + $season)->shuffle(range(0, max(self::MIN_BANDS, $players) - 1));

        return \array_slice($seats, 0, $players);
    }

    /** @return array<int, BotStyle> все места — боты */
    public static function bots(int $season): array
    {
        return SeededRandom::fromSeed($season)->shuffle(BotStyles::all());
    }

    /** У летописи свой случай: от сида мира, как у ботов, но другой. */
    public static function chronicle(int $season): ChronicleState
    {
        return ChronicleState::start((self::WORLD_SEED + $season) * 7 + 2);
    }

    /**
     * @param array<int, BotStyle> $bots
     * @param array<int, string>   $princes номер дружины человека → имя его князя
     */
    public static function build(Balance $balance, int $season, array $bots, array $princes = []): Game
    {
        return SeasonBuilder::build($balance, self::WORLD_SEED + $season, $bots, $princes);
    }
}
