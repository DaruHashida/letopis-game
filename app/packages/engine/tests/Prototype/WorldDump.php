<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\World\World;
use Poka\Engine\World\WorldGenerator;

/**
 * Мир текстом — в том же виде, что у dump_world.py.
 */
final class WorldDump
{
    private const SIDES = ['восток', 'юго-восток', 'юг', 'юго-запад', 'запад', 'северо-запад', 'север', 'северо-восток'];

    public static function ofSeed(int $seed): string
    {
        $random = SeededRandom::fromSeed($seed);
        $world = (new WorldGenerator(new Balance()))->generate($random);

        // Первое 32-битное слово после постройки: случай израсходован одинаково.
        return self::of($world).'random '.$random->int(0, 0xFFFFFFFE)."\n";
    }

    public static function of(World $world): string
    {
        $lines = [];
        $furs = 0.0;
        for ($y = 0; $y < $world->size(); ++$y) {
            $row = '';
            for ($x = 0; $x < $world->size(); ++$x) {
                $cell = new Cell($x, $y);
                $row .= $world->terrain($cell)->value;
                $furs += $world->forest()->left($cell);
            }
            $lines[] = $row;
        }
        $lines[] = 'starts '.self::cells($world->starts());
        $lines[] = 'capital '.self::cell($world->capital()->cell());
        foreach ($world->villages() as $village) {
            $words = $world->oldTimersWords($village);
            $lines[] = \sprintf(
                'village %s %s %s; %s',
                self::cell($village->cell()),
                $village->isMarket() ? 'market' : 'plain',
                self::side($words->side),
                $words->distance->value,
            );
        }
        $next = [];
        foreach ($world->roads()->routes() as $route) {
            $lines[] = \sprintf('route %s: %s', self::cell($route->from), self::cells($route->cells));
            foreach ([$route->from, ...$route->cells] as $cell) {
                $step = $world->roads()->next($cell);
                \assert(null !== $step);
                $next[$cell->key()] = \sprintf('next %s %s', self::cell($cell), self::cell($step));
            }
        }
        ksort($next);
        array_push($lines, ...array_values($next));
        foreach ($world->dangers() as $key => $kind) {
            $lines[] = \sprintf('danger %s %s', self::cell(Cell::fromKey($key)), $kind->value);
        }
        $lines[] = \sprintf('furs %d', $furs);

        return implode("\n", $lines)."\n";
    }

    private static function side(Side $side): string
    {
        return self::SIDES[$side->value];
    }

    private static function cell(Cell $cell): string
    {
        return $cell->x.','.$cell->y;
    }

    /** @param list<Cell> $cells */
    private static function cells(array $cells): string
    {
        return implode(' ', array_map(self::cell(...), $cells));
    }
}
