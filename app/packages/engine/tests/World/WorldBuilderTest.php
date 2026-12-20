<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\World;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\Village;
use Poka\Engine\World\World;
use Poka\Engine\World\WorldBuilder;
use Poka\Engine\World\WorldGenerator;
use Poka\Engine\World\WorldNotBuilt;

final class WorldBuilderTest extends TestCase
{
    #[TestDox('Пятно леса растёт от случайной своей клетки к случайному соседу, за край не выходит')]
    public function testForestPatch(): void
    {
        $balance = self::balance(forestsPerArea: 13, forestGrowth: 3);
        $random = new ScriptedRandom(
            3, 3, // зажили с клетки (3, 3)
            0, 0, // от неё на восток
            1, 0, // от новой на восток — край карты
            1, 3, // от новой на север
            3, 0, // столица
        );
        $builder = WorldBuilder::onField($balance, $random)->growForests()->placeStarts()->placeCapital();

        self::assertSame(['FFFCF', 'FFFFF', 'FFFFW', 'FFFWW', 'FFFFF'], self::draw($builder->build()));
        self::assertTrue($random->isSpent());
    }

    #[TestDox('Прямой кряж изгибается, бросок за краем карты гор не ставит')]
    public function testRidge(): void
    {
        $balance = self::balance(ridgesPerArea: 13, ridgeLengthMin: 3, ridgeLengthMax: 3);
        $random = new ScriptedRandom(
            3, 2, 0, 3, // из (3, 2) на восток, три клетки
            0, 3, // y + 1 → (4, 3); бросок по x не в счёт
            0, 1, // прямо → (5, 3), за краем
            0, 1,
            0, 0, // столица
        );
        $world = WorldBuilder::onField($balance, $random)->raiseRidges()->placeStarts()->placeCapital()->build();

        self::assertSame(['CFFFF', 'FFFFF', 'FFFMF', 'FFFFM', 'FFFFF'], self::draw($world));
        self::assertTrue($random->isSpent());
    }

    public function testStartsKeepDistanceAndBecomeField(): void
    {
        $balance = self::balance(bandCount: 2, startMinDistance: 4);
        $random = new ScriptedRandom(0, 0, 1, 2, 2, 2, 4, 0); // (1, 2) — в трёх шагах, отказ
        $world = WorldBuilder::onTerrain($balance, $random, Scenario::terrain('WWWWW', 'WWWWW', 'WWWWW', 'WWWWW', 'WWWWW'))
            ->placeStarts()
            ->placeCapital()
            ->build();

        self::assertEquals([new Cell(0, 0), new Cell(2, 2)], $world->starts());
        self::assertSame(['FWWWC', 'WWWWW', 'WWFWW', 'WWWWW', 'WWWWW'], self::draw($world));
    }

    public function testTooFewStarts(): void
    {
        $builder = WorldBuilder::onField(self::balance(bandCount: 2, startMinDistance: 99), SeededRandom::fromSeed(1));

        $this->expectException(WorldNotBuilt::class);
        $builder->placeStarts();
    }

    public function testCapitalAvoidsMountainsAndStarts(): void
    {
        $balance = self::balance(bandCount: 1, capitalMinStartDistance: 3);
        $random = new ScriptedRandom(0, 0, 4, 4, 1, 1, 2, 1);
        $world = WorldBuilder::onTerrain($balance, $random, Scenario::terrain('FFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFM'))
            ->placeStarts()
            ->placeCapital()
            ->build();

        self::assertEquals(new Cell(2, 1), $world->capital()->cell());
    }

    public function testNoPlaceForCapital(): void
    {
        $builder = WorldBuilder::onTerrain(self::balance(), SeededRandom::fromSeed(1), Scenario::terrain('MM', 'MM'));

        $this->expectException(WorldNotBuilt::class);
        $builder->placeCapital();
    }

    #[TestDox('Деревня не встаёт на горы, столицу, старт и вплотную к столице или другой деревне')]
    public function testVillagePlacesAndNames(): void
    {
        $balance = self::balance(bandCount: 1, villageCount: 2, villageMinDistance: 2, villageMinCapitalDistance: 2);
        $random = new ScriptedRandom(
            0, 4, // старт
            0, 0, // столица
            4, 4, // горы
            0, 4, // старт
            1, 1, // у столицы
            2, 0, // годится
            3, 1, // рядом с деревней
            2, 2, // годится
        );
        $world = WorldBuilder::onTerrain($balance, $random, Scenario::terrain('FFFFF', 'FFFFF', 'FFSFF', 'FFFFF', 'FFFFM'))
            ->placeStarts()
            ->placeCapital()
            ->placeVillages()
            ->build();

        self::assertSame(['CFVFF', 'FFFFF', 'FFVFF', 'FFFFF', 'FFFFM'], self::draw($world));
        self::assertSame(['Ольховка', 'Заречье'], array_map(static fn (Village $v): string => $v->name(), $world->villages()));
        self::assertTrue($random->isSpent());
    }

    #[TestDox('Торги берутся вразброс, недостающие — по порядку деревень')]
    public function testMarkets(): void
    {
        $balance = self::balance(villageCount: 3, villageMinDistance: 1, villageMinCapitalDistance: 1, marketCount: 2, marketMinDistance: 4);
        $villages = [0, 4, 1, 4, 4, 4];

        $spread = self::withVillages($balance, $villages, 0.9, 0.5, 0.1);
        self::assertSame([true, false, true], $spread);

        $closer = self::withVillages($balance->with(['marketMinDistance' => 9]), $villages, 0.9, 0.5, 0.1);
        self::assertSame([true, false, true], $closer, 'выбрана третья, добрана первая');
    }

    #[TestDox('Трасса идёт по шансу |dx| / (|dx| + |dy|); горы остаются перевалом, часть клеток зарастает')]
    public function testRoad(): void
    {
        $balance = self::balance(villageCount: 1, roadCount: 1, roadMinDistance: 4);
        $random = new ScriptedRandom(
            0, 0, // столица
            3, 2, // деревня
            0.59, // 3/5 — на запад: (2, 2)
            0.5,  // 2/4 — уже на север: (2, 1), горы
            0.1,  // на запад: (1, 1)
            0.1,  // на запад: (0, 1); дальше — столица
            0.29, // (2, 2) заросла
            0.3,  // (1, 1) мощёная
            0.9,  // (0, 1) мощёная
        );
        $world = WorldBuilder::onTerrain($balance, $random, Scenario::terrain('FFFF', 'FFMF', 'FFSF', 'FFFF'))
            ->placeCapital()
            ->placeVillages()
            ->layRoads()
            ->build();

        self::assertSame(['CFFF', 'RRMF', 'FFSV', 'FFFF'], self::draw($world));
        self::assertEquals([new Cell(2, 2), new Cell(2, 1), new Cell(1, 1), new Cell(0, 1)], $world->roads()->routes()[0]->cells);
        self::assertTrue($random->isSpent());
    }

    #[TestDox('Ближняя деревня и вторая с той же стороны дороги не получают')]
    public function testRoadsFromDifferentSides(): void
    {
        $balance = self::balance(villageCount: 3, villageMinDistance: 1, villageMinCapitalDistance: 1, roadCount: 3, roadMinDistance: 3);
        $random = new ScriptedRandom(0, 0, 4, 0, 3, 0, 1, 1, 0.9, 0.9, 0.9);
        $world = WorldBuilder::onField($balance, $random)->placeCapital()->placeVillages()->layRoads()->build();

        self::assertCount(1, $world->roads()->routes());
        self::assertEquals(new Cell(4, 0), $world->roads()->routes()[0]->from);
        self::assertSame('CRRVV', self::draw($world)[0], 'деревню на трассе не мостят');
    }

    public function testDangersAvoidStartsAndRoads(): void
    {
        $balance = self::balance(bandCount: 1, dangerShare: 1.0);
        $random = new ScriptedRandom(0, 0, 2, 0, 1, 1);
        $world = WorldBuilder::onTerrain($balance, $random, Scenario::terrain('FFF', 'FFR', 'WMS'))
            ->placeStarts()
            ->placeCapital()
            ->scatterDangers()
            ->build();

        $kinds = [];
        foreach ($world->dangers() as $key => $kind) {
            $cell = Cell::fromKey($key);
            $kinds["{$cell->x},{$cell->y}"] = $kind->value;
        }
        self::assertSame(['0,2' => 'медведь', '2,2' => 'полынья'], $kinds);
        self::assertTrue($random->isSpent());
    }

    #[TestDox('Перевал на дороге путём не считается')]
    public function testUnreachableCapital(): void
    {
        $balance = self::balance(bandCount: 1);
        $terrain = Scenario::terrain('FMF', 'FMF', 'FMF');
        $builder = WorldBuilder::onTerrain($balance, new ScriptedRandom(0, 0, 2, 2), $terrain)->placeStarts()->placeCapital();

        $this->expectException(WorldNotBuilt::class);
        $builder->checkCapitalReachable();
    }

    public function testReachableCapital(): void
    {
        $terrain = Scenario::terrain('FMF', 'FMF', 'FSF');
        $world = WorldBuilder::onTerrain(self::balance(bandCount: 1), new ScriptedRandom(0, 0, 2, 0), $terrain)
            ->placeStarts()
            ->placeCapital()
            ->checkCapitalReachable()
            ->build();

        self::assertEquals(new Cell(2, 0), $world->capital()->cell());
    }

    public function testStepsNeedCapital(): void
    {
        $this->expectException(\LogicException::class);
        WorldBuilder::onField(self::balance(), new ScriptedRandom())->build();
    }

    #[TestDox('Генератор начинает заново и сдаётся после отведённых попыток')]
    public function testGeneratorGivesUp(): void
    {
        $random = new class implements RandomSource {
            public int $attempts = 0;

            public function float(): float
            {
                return 0.0;
            }

            public function uniform(float $lo, float $hi): float
            {
                return $lo;
            }

            public function int(int $min, int $max): int
            {
                ++$this->attempts;

                return $min;
            }

            public function chance(float $p): bool
            {
                return false;
            }

            public function pick(array $items): mixed
            {
                return $items[0];
            }

            public function shuffle(array $items): array
            {
                return $items;
            }
        };
        $balance = self::balance(bandCount: 2, startMinDistance: 1, startAttempts: 5, worldAttempts: 3);

        try {
            (new WorldGenerator($balance))->generate($random);
            self::fail('Двум стартам в одной клетке не встать.');
        } catch (WorldNotBuilt $failure) {
            self::assertStringContainsString('3', $failure->getMessage());
            self::assertSame(3 * 5 * 2, $random->attempts);
        }
    }

    /**
     * @param list<int> $cells
     *
     * @return list<bool> торг ли каждая из деревень
     */
    private static function withVillages(Balance $balance, array $cells, float ...$order): array
    {
        $world = WorldBuilder::onField($balance, new ScriptedRandom(2, 0, ...$cells, ...$order))
            ->placeCapital()
            ->placeVillages()
            ->chooseMarkets()
            ->build();

        return array_map(static fn (Village $village): bool => $village->isMarket(), $world->villages());
    }

    /** Маленький мир 5 × 5, где всё, о чём тест не просит, выключено. */
    private static function balance(int|float ...$overrides): Balance
    {
        $named = [];
        foreach ($overrides as $name => $value) {
            $named[(string) $name] = $value;
        }

        return (new Balance())->with([
            'mapSize' => 5,
            'bandCount' => 0,
            'capitalMinEdge' => 0,
            'capitalMinStartDistance' => 1,
            'villageCount' => 0,
            ...$named,
        ]);
    }

    /** @return list<string> */
    private static function draw(World $world): array
    {
        $rows = [];
        for ($y = 0; $y < $world->size(); ++$y) {
            $row = '';
            for ($x = 0; $x < $world->size(); ++$x) {
                $row .= $world->terrain(new Cell($x, $y))->value;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
