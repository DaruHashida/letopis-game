<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Support;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\World\World;

/**
 * Сезон на нарисованной карте: для проверок, где важен целый тик.
 */
final class Arena
{
    /** @param list<Band> $bands по id */
    public static function game(World $world, array $bands, ?RandomSource $random = null, int $tick = 1): Game
    {
        $random ??= SeededRandom::fromSeed(1);

        return SeasonBuilder::assemble(new Balance(mapSize: $world->size()), $world, $bands, $random, new Newcomers($random), $tick);
    }

    /** Наказ в силе с этого тика, «здесь» — где дружина стоит. */
    public static function order(Band $band, int $tick, Nrav $nrav, OrderStep ...$steps): void
    {
        $band->follow(new PlanCursor(new Order($nrav, array_values($steps)), $tick, $band->pos()));
    }

    /** Дружина знает весь мир, но нигде не была. */
    public static function knowAll(Band $band, World $world): void
    {
        for ($y = 0; $y < $world->size(); ++$y) {
            for ($x = 0; $x < $world->size(); ++$x) {
                $band->knowledge()->learnTerrain(new Cell($x, $y), $world->terrain(new Cell($x, $y)), 0);
            }
        }
    }

    /** Дружина с людьми такого здоровья, что сила — ровно $strength. */
    public static function band(int $id, Cell $at, float $strength): Band
    {
        $healths = array_fill(0, (int) ceil($strength), 100.0);
        $healths[\count($healths) - 1] = 100 * ($strength - \count($healths) + 1);

        return Scenario::numberedBand($id, $at, ...$healths);
    }

    /** @return list<GameEvent> */
    public static function tick(Game $game): array
    {
        return $game->advanceTo($game->clock()->tick() + 1);
    }

    /**
     * Контекст тика с готовой видимостью — для проверки одного решения.
     *
     * @param array<int, list<int>> $visible
     * @param list<int>             $arrived
     */
    public static function context(Game $game, array $visible = [], array $arrived = []): TickContext
    {
        $ctx = new TickContext($game);
        $ctx->setVisible($visible);
        $ctx->setArrived($arrived);

        return $ctx;
    }
}
