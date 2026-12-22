<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\CellSigns;
use Poka\Engine\Band\Knowledge;
use Poka\Engine\Band\Transit;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Gait;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Rules\Movement\Explorer;
use Poka\Engine\Rules\Movement\MoveTime;
use Poka\Engine\Rules\Movement\Pathfinder;
use Poka\Engine\Rules\Movement\RiskMap;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\Terrain;

/** Правило 06. */
final class MovementTest extends TestCase
{
    public function testMoveTimeTable(): void
    {
        $times = [];
        foreach (Terrain::cases() as $terrain) {
            $times[$terrain->value] = [MoveTime::into($terrain, Gait::Normal), MoveTime::into($terrain, Gait::Stealth)];
        }

        self::assertSame(
            ['F' => [9, 10], 'W' => [15, 17], 'S' => [30, 34], 'M' => [9, 10], 'R' => [6, 7], 'V' => [9, 10], 'C' => [9, 10]],
            $times,
        );
    }

    public function testRetreatIgnoresGait(): void
    {
        self::assertSame(17, Transit::step(new Cell(1, 0), Terrain::Forest, Gait::Stealth)->ticksLeft);
        self::assertSame(15, Transit::retreat(new Cell(1, 0), Terrain::Forest)->ticksLeft);
    }

    #[TestDox('Путь выбирает дешёвую местность, а не короткую дорогу')]
    public function testCheapestPath(): void
    {
        $knowledge = self::knows('FSF', 'RRR', 'FFF');

        self::assertSame('0,1 1,1 2,1 2,0', self::path($knowledge, new Cell(0, 0), new Cell(2, 0)));
    }

    #[TestDox('Из двух равных путей — всегда один и тот же')]
    public function testEqualPaths(): void
    {
        $knowledge = self::knows('FFF', 'FMF', 'FFF');

        self::assertSame('0,0 1,0 2,0 2,1', self::path($knowledge, new Cell(0, 1), new Cell(2, 1)));
    }

    public function testKnownDangerIsAvoidedAtAnyCost(): void
    {
        $knowledge = self::knows('FFF', 'SSS', 'MMM');
        $knowledge->markDanger(new Cell(1, 0));

        self::assertSame('0,1 1,1 2,1 2,0', self::path($knowledge, new Cell(0, 0), new Cell(2, 0)));
        $knowledge->markDanger(new Cell(1, 1));
        self::assertNull(self::path($knowledge, new Cell(0, 0), new Cell(2, 0)));
    }

    #[TestDox('Неизвестная клетка: как цель — можно, насквозь — только с разрешения')]
    public function testUnknownCells(): void
    {
        $knowledge = self::knows('F..');

        self::assertSame('1,0', self::path($knowledge, new Cell(0, 0), new Cell(1, 0)));
        self::assertNull(self::path($knowledge, new Cell(0, 0), new Cell(2, 0)));
        self::assertSame('1,0 2,0', self::path($knowledge, new Cell(0, 0), new Cell(2, 0), throughUnknown: true));
    }

    #[TestDox('Неизвестная клетка стоит 12: одна короче объезда по дороге, три подряд — уже нет')]
    public function testUnknownCellCost(): void
    {
        self::assertSame('1,0 2,0', self::path(self::knows('F.F', 'RRR'), new Cell(0, 0), new Cell(2, 0), throughUnknown: true));
        self::assertSame(
            '0,1 1,1 2,1 3,1 4,1 4,0',
            self::path(self::knows('F...F', 'RRRRR'), new Cell(0, 0), new Cell(4, 0), throughUnknown: true),
        );
    }

    public function testStartIsNotGoal(): void
    {
        $knowledge = self::knows('VFV');
        $path = self::pathfinder(3)->find($knowledge, new Cell(0, 0), static fn (int $key): bool => Terrain::Village === $knowledge->terrain(Cell::fromKey($key)));

        self::assertEquals(['path' => [new Cell(1, 0), new Cell(2, 0)], 'cost' => 18.0], $path);
    }

    #[TestDox('С весом риска дружина обходит подозрительные клетки')]
    public function testRiskyPath(): void
    {
        $knowledge = self::knows('FFF', 'RRR');
        foreach ([[0, 0], [0, 1], [1, 1], [2, 1]] as [$x, $y]) {
            $knowledge->visit(new Cell($x, $y), new CellSigns(true, false, false));
        }

        self::assertSame('1,0 2,0', self::path($knowledge, new Cell(0, 0), new Cell(2, 0)));
        self::assertSame('0,1 1,1 2,1 2,0', self::path($knowledge, new Cell(0, 0), new Cell(2, 0), riskWeight: 1.0));
    }

    #[TestDox('Приметы при трёх непроверенных соседях: риск каждого 1/3, а когда беда уже известна — 1/6')]
    public function testRiskByOmens(): void
    {
        $knowledge = self::knows(...array_fill(0, 11, str_repeat('F', 11)));
        $knowledge->visit(new Cell(5, 5), new CellSigns(true, false, false));
        foreach ([[4, 4], [5, 4], [4, 5], [4, 6]] as [$x, $y]) {
            $knowledge->visit(new Cell($x, $y), new CellSigns(true, false, false));
        }
        $knowledge->learnTerrain(new Cell(6, 4), Terrain::Mountains, 0);
        // Непроверенные соседи (5, 5): (6, 5), (6, 6), (5, 6). Гора не в счёт.
        self::assertSame(1 / 3, self::risk($knowledge, 6, 6));
        self::assertSame(0.0, self::risk($knowledge, 4, 4));
        self::assertSame(0.12, self::risk($knowledge, 9, 9));

        $knowledge->learnTerrain(new Cell(6, 4), Terrain::Field, 0);
        $knowledge->markDanger(new Cell(6, 4));
        self::assertSame(1 / 6, self::risk($knowledge, 6, 6));
        self::assertSame(1.0, self::risk($knowledge, 6, 4));
    }

    #[TestDox('Риск — наибольший из тех, о чём говорят приметы вокруг')]
    public function testStrongestOmenWins(): void
    {
        $knowledge = self::knows('FFF', 'FFF', 'FFF');
        $knowledge->visit(new Cell(0, 0), new CellSigns(true, false, false));
        $knowledge->visit(new Cell(2, 0), new CellSigns(true, false, false));
        $knowledge->visit(new Cell(2, 1), new CellSigns(true, false, false));
        $knowledge->visit(new Cell(0, 1), new CellSigns(true, false, false));

        // (0, 0) и (2, 0) подозревают (1, 0) и (1, 1); у остальных подозреваемых больше.
        self::assertSame(0.5, (new RiskMap(new Balance(mapSize: 3), $knowledge))->risk((new Cell(1, 1))->key()));
    }

    public function testExploresTowardsSide(): void
    {
        $band = self::bandAt(new Cell(5, 5), Gait::Normal);
        $explorer = new Explorer(new Balance(mapSize: 11), self::pathfinder(11));

        foreach ([[Side::North, 5, 4], [Side::South, 5, 6], [Side::West, 4, 5], [Side::East, 6, 5]] as [$side, $x, $y]) {
            self::assertEquals([new Cell($x, $y)], $explorer->path($band, $side), $side->name);
        }
    }

    public function testExplorerLikesRoads(): void
    {
        $band = self::bandAt(new Cell(5, 5), Gait::Normal);
        $band->knowledge()->learnTerrain(new Cell(5, 6), Terrain::Road, 0);

        self::assertEquals([new Cell(5, 6)], (new Explorer(new Balance(mapSize: 11), self::pathfinder(11)))->path($band, Side::North));
    }

    #[TestDox('При равной оценке — меньший x, потом y')]
    public function testEqualTargets(): void
    {
        $band = self::bandAt(new Cell(5, 5), Gait::Normal);
        $explorer = new Explorer(new Balance(mapSize: 11), self::pathfinder(11));

        self::assertEquals([new Cell(5, 4)], $explorer->path($band, Side::NorthEast));
        self::assertEquals([new Cell(5, 4)], $explorer->path(self::bandAt(new Cell(5, 5), Gait::Stealth), Side::NorthEast));
        self::assertEquals([new Cell(4, 5)], $explorer->path($band, Side::SouthWest));
    }

    #[TestDox('Из равных клеток лучше та, вокруг которой больше неизвестного')]
    public function testExplorerPrefersUnknownAround(): void
    {
        $band = self::bandAt(new Cell(5, 5), Gait::Normal);
        $band->knowledge()->learnTerrain(new Cell(5, 3), Terrain::Field, 0);

        self::assertEquals([new Cell(6, 5)], (new Explorer(new Balance(mapSize: 11), self::pathfinder(11)))->path($band, Side::NorthEast));
    }

    #[TestDox('«Тихо» сторонится подозрительной клетки, прочие идут прямо')]
    public function testQuietExplorerIsCareful(): void
    {
        $explorer = new Explorer(new Balance(mapSize: 11), self::pathfinder(11));
        $target = static function (Gait $gait) use ($explorer): ?Cell {
            $band = self::bandAt(new Cell(5, 5), $gait);
            $knowledge = $band->knowledge();
            // Все соседи, кроме северного, проверены: примета говорит о нём.
            $knowledge->visit(new Cell(5, 5), new CellSigns(true, false, false));
            foreach ([[3, 5], [7, 5], [5, 7], [3, 7], [7, 7], [3, 3], [7, 3]] as [$x, $y]) {
                $knowledge->visit(new Cell($x, $y), new CellSigns(false, false, false));
            }

            return $explorer->path($band, Side::North)[0] ?? null;
        };

        self::assertEquals(new Cell(5, 4), $target(Gait::Normal));
        self::assertNotEquals(new Cell(5, 4), $target(Gait::Stealth));
    }

    public function testNothingLeftToExplore(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100);
        $band->knowledge()->learnTerrain(new Cell(0, 0), Terrain::Field, 0);
        $band->knowledge()->learnTerrain(new Cell(1, 0), Terrain::Mountains, 0);
        $band->knowledge()->visit(new Cell(0, 0), new CellSigns(false, false, false));
        $band->knowledge()->markDanger(new Cell(0, 1));

        self::assertNull((new Explorer(new Balance(mapSize: 2), self::pathfinder(2)))->path($band, Side::East));
    }

    private static function bandAt(Cell $cell, Gait $gait): Band
    {
        $band = Scenario::band($cell, 100);
        // Скрытно ходит только «тихо».
        Scenario::nrav($band, Gait::Stealth === $gait ? Nrav::Quiet : Nrav::Firm);
        $band->knowledge()->learnTerrain($cell, Terrain::Field, 0);
        $band->knowledge()->visit($cell, new CellSigns(false, false, false));
        foreach ($cell->neighbours8(11) as $neighbour) {
            $band->knowledge()->learnTerrain($neighbour, Terrain::Field, 0);
        }

        return $band;
    }

    /** Знание по рисунку, точка — неизвестная клетка. */
    private static function knows(string ...$rows): Knowledge
    {
        $knowledge = new Knowledge();
        self::learn($knowledge, ...$rows);

        return $knowledge;
    }

    private static function learn(Knowledge $knowledge, string ...$rows): void
    {
        foreach (array_values($rows) as $y => $row) {
            foreach (str_split($row) as $x => $code) {
                if ('.' !== $code) {
                    $knowledge->learnTerrain(new Cell($x, $y), Terrain::from($code), 0);
                }
            }
        }
    }

    private static function pathfinder(int $mapSize): Pathfinder
    {
        return new Pathfinder(new Balance(mapSize: $mapSize));
    }

    private static function risk(Knowledge $knowledge, int $x, int $y): float
    {
        return (new RiskMap(new Balance(mapSize: 11), $knowledge))->risk((new Cell($x, $y))->key());
    }

    private static function path(Knowledge $knowledge, Cell $from, Cell $to, bool $throughUnknown = false, float $riskWeight = 0.0): ?string
    {
        $found = self::pathfinder(5)->find($knowledge, $from, static fn (int $key): bool => $key === $to->key(), $throughUnknown, $riskWeight);

        return null === $found ? null : implode(' ', array_map(static fn (Cell $cell): string => "$cell->x,$cell->y", $found['path']));
    }
}
