<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\World;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\World\DangerKind;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\Village;
use Poka\Engine\World\World;
use Poka\Engine\World\WorldGenerator;

/**
 * «Проверки для тестов» из правила 01 — на двухстах картах.
 */
#[CoversNothing]
final class WorldRulesTest extends TestCase
{
    private const SEEDS = 200;

    /** @var array<int, World> */
    private static array $worlds = [];

    public static function setUpBeforeClass(): void
    {
        $generator = new WorldGenerator(new Balance());
        for ($seed = 0; $seed < self::SEEDS; ++$seed) {
            self::$worlds[$seed] = $generator->generate(SeededRandom::fromSeed($seed));
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$worlds = [];
    }

    public function testCounts(): void
    {
        foreach (self::$worlds as $seed => $world) {
            $markets = array_filter($world->villages(), static fn (Village $v): bool => $v->isMarket());

            self::assertSame(26, $world->size());
            self::assertCount(8, $world->starts(), "сид $seed");
            self::assertCount(12, $world->villages(), "сид $seed");
            self::assertCount(4, $markets, "сид $seed");
            self::assertCount(67, $world->dangers(), "сид $seed");
            self::assertContains(\count($world->roads()->routes()), [2, 3], "сид $seed");
        }
    }

    public function testEveryCompanyGetsItsWorld(): void
    {
        for ($players = 9; $players <= 16; ++$players) {
            $balance = Balance::forPlayers($players);
            for ($seed = 0; $seed < 20; ++$seed) {
                $world = (new WorldGenerator($balance))->generate(SeededRandom::fromSeed($seed));
                $names = array_map(static fn (Village $v): string => $v->name(), $world->villages());

                self::assertCount($players, $world->starts());
                self::assertCount($balance->villageCount, $names, "людей $players, сид $seed");
                self::assertSame($names, array_unique($names), 'двух деревень с одним именем не бывает');
                self::assertGreaterThanOrEqual(2, \count($world->roads()->routes()), "людей $players, сид $seed");
            }
        }
    }

    public function testVillagesStandApart(): void
    {
        foreach (self::$worlds as $seed => $world) {
            $villages = $world->villages();
            foreach ($villages as $i => $village) {
                self::assertSame(Terrain::Village, $world->terrain($village->cell()), "сид $seed");
                self::assertSame($village, $world->villageAt($village->cell()));
                self::assertGreaterThanOrEqual(3, $village->cell()->cheb($world->capital()->cell()), "сид $seed");
                foreach (\array_slice($villages, $i + 1) as $other) {
                    self::assertGreaterThanOrEqual(4, $village->cell()->cheb($other->cell()), "сид $seed");
                }
            }
        }
    }

    public function testStartsAndCapitalStandApart(): void
    {
        foreach (self::$worlds as $seed => $world) {
            $capital = $world->capital()->cell();
            self::assertSame(Terrain::Capital, $world->terrain($capital));
            self::assertGreaterThanOrEqual(3, min($capital->x, $capital->y), "сид $seed");
            self::assertLessThanOrEqual(22, max($capital->x, $capital->y), "сид $seed");
            foreach ($world->starts() as $i => $start) {
                self::assertGreaterThanOrEqual(10, $start->manh($capital), "сид $seed");
                foreach (\array_slice($world->starts(), $i + 1) as $other) {
                    self::assertGreaterThanOrEqual(8, $start->manh($other), "сид $seed");
                }
            }
        }
    }

    public function testDangersLieOnlyWhereTheyMay(): void
    {
        foreach (self::$worlds as $seed => $world) {
            foreach ($world->dangers() as $key => $kind) {
                $cell = Cell::fromKey($key);
                self::assertSame($kind, $world->dangerAt($cell));
                self::assertContains($kind, DangerKind::forTerrain($world->terrain($cell)), "сид $seed");
                foreach ($world->starts() as $start) {
                    self::assertGreaterThan(1, $start->cheb($cell), "сид $seed");
                }
            }
        }
    }

    public function testRoutesLeadToCapital(): void
    {
        $mountainRoutes = 0;
        foreach (self::$worlds as $seed => $world) {
            $sides = [];
            foreach ($world->roads()->routes() as $route) {
                $capital = $world->capital()->cell();
                $sides[] = Side::between($capital, $route->from)->value;
                self::assertNotNull($world->villageAt($route->from));
                self::assertGreaterThanOrEqual(6, $route->from->manh($capital), "сид $seed");
                self::assertCount($route->from->manh($capital) - 1, $route->cells, 'трасса не петляет');

                $cell = $route->from;
                for ($steps = 0; !$cell->equals($capital); ++$steps) {
                    $next = $world->roads()->next($cell);
                    self::assertNotNull($next, "сид $seed");
                    self::assertSame(1, $cell->manh($next), "сид $seed");
                    self::assertLessThan(52, $steps, "сид $seed: дорога ходит по кругу");
                    $cell = $next;
                }
                foreach ($route->cells as $onRoute) {
                    if (Terrain::Mountains === $world->terrain($onRoute)) {
                        ++$mountainRoutes;
                        break;
                    }
                }
            }
            self::assertSame($sides, array_unique($sides), "сид $seed: на одну сторону — одна дорога");
        }
        self::assertGreaterThan(0, $mountainRoutes, 'перевалы встречаются');
    }

    public function testEveryStartReachesCapital(): void
    {
        foreach (self::$worlds as $seed => $world) {
            foreach ($world->starts() as $start) {
                self::assertTrue(self::pathExists($world, $start, $world->capital()->cell()), "сид $seed");
            }
        }
    }

    public function testForestsAreFull(): void
    {
        foreach (self::$worlds as $world) {
            for ($x = 0; $x < $world->size(); ++$x) {
                for ($y = 0; $y < $world->size(); ++$y) {
                    $cell = new Cell($x, $y);
                    $expected = Terrain::Forest === $world->terrain($cell) ? 30.0 : 0.0;
                    self::assertSame($expected, $world->forest()->left($cell));
                }
            }
        }
    }

    private static function pathExists(World $world, Cell $from, Cell $to): bool
    {
        $seen = [$from->key() => true];
        $stack = [$from];
        while ([] !== $stack) {
            $cell = array_pop($stack);
            if ($cell->equals($to)) {
                return true;
            }
            foreach ($cell->neighbours4($world->size()) as $next) {
                if (!isset($seen[$next->key()]) && Terrain::Mountains !== $world->terrain($next)) {
                    $seen[$next->key()] = true;
                    $stack[] = $next;
                }
            }
        }

        return false;
    }
}
