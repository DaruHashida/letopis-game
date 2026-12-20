<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\World;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\World\Capital;
use Poka\Engine\World\DangerEffect;
use Poka\Engine\World\DangerKind;
use Poka\Engine\World\DistanceBand;
use Poka\Engine\World\OldTimersWords;
use Poka\Engine\World\RoadNetwork;
use Poka\Engine\World\Route;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\Village;
use Poka\Engine\World\WorldGenerator;

final class WorldPartsTest extends TestCase
{
    public function testMoveTimes(): void
    {
        $times = [];
        foreach (Terrain::cases() as $terrain) {
            $times[$terrain->value] = $terrain->baseMoveTime();
        }

        self::assertSame(['F' => 9, 'W' => 15, 'S' => 30, 'M' => 9, 'R' => 6, 'V' => 9, 'C' => 9], $times);
    }

    public function testOnlyMountainsAreImpassable(): void
    {
        $closed = array_filter(Terrain::cases(), static fn (Terrain $terrain): bool => !$terrain->passable());

        self::assertSame([Terrain::Mountains], array_values($closed));
    }

    /** @return iterable<string, array{DangerKind, DangerEffect}> */
    public static function dangerEffects(): iterable
    {
        yield 'медведь' => [DangerKind::Bear, new DangerEffect(60, 110, 0, 6)];
        yield 'волки' => [DangerKind::Wolves, new DangerEffect(30, 60, 8, 18)];
        yield 'засека' => [DangerKind::Abatis, new DangerEffect(20, 45, 5, 15, 0.0, 18)];
        yield 'овраг' => [DangerKind::Ravine, new DangerEffect(40, 80, 5, 10, 0.0, 12)];
        yield 'трясина' => [DangerKind::Quagmire, new DangerEffect(50, 100, 5, 10, 0.5, 6)];
        yield 'полынья' => [DangerKind::IceHole, new DangerEffect(50, 100, 5, 10, 0.5, 6)];
    }

    #[DataProvider('dangerEffects')]
    public function testDangerEffect(DangerKind $kind, DangerEffect $expected): void
    {
        self::assertEquals($expected, $kind->effect());
        self::assertGreaterThanOrEqual(2, \count($kind->omens()));
    }

    /** @return iterable<int, array{int, DistanceBand}> */
    public static function distances(): iterable
    {
        yield 5 => [5, DistanceBand::UnderDay];
        yield 6 => [6, DistanceBand::AboutDay];
        yield 9 => [9, DistanceBand::AboutDay];
        yield 10 => [10, DistanceBand::DayAndHalf];
        yield 13 => [13, DistanceBand::DayAndHalf];
        yield 14 => [14, DistanceBand::TwoDaysOrMore];
    }

    #[DataProvider('distances')]
    public function testDistanceBand(int $steps, DistanceBand $expected): void
    {
        self::assertSame($expected, DistanceBand::fromSteps($steps));
    }

    public function testOldTimersSpeakFromTheirVillage(): void
    {
        $words = OldTimersWords::about(new Cell(2, 10), new Cell(8, 10));

        self::assertSame(Side::East, $words->side);
        self::assertSame(DistanceBand::AboutDay, $words->distance);
    }

    public function testVillageClosesDay(): void
    {
        $village = new Village(new Cell(1, 1), 'Ольховка', true);
        $village->recordSale(12.5);
        $village->recordSale(3.0);
        $village->recordHire();
        self::assertSame([15.5, 0.0, 1], [$village->soldToday(), $village->soldYesterday(), $village->hiredToday()]);

        $village->closeDay();

        self::assertSame([0.0, 15.5, 0], [$village->soldToday(), $village->soldYesterday(), $village->hiredToday()]);
    }

    public function testRoadsMergeBeforeCapital(): void
    {
        $fork = new Cell(2, 1);
        $first = new Route(new Cell(0, 1), [new Cell(1, 1), $fork]);
        $second = new Route(new Cell(2, 3), [new Cell(2, 2), $fork]);
        $roads = new RoadNetwork([$first, $second], new Cell(3, 1));

        self::assertEquals($fork, $roads->next(new Cell(1, 1)));
        self::assertEquals($fork, $roads->next(new Cell(2, 2)));
        self::assertEquals(new Cell(3, 1), $roads->next($fork));
        self::assertTrue($roads->isOnRoute(new Cell(0, 1)), 'деревня-начало — на трассе');
        self::assertFalse($roads->isOnRoute(new Cell(3, 1)), 'столица — уже нет');
        self::assertNull($roads->next(new Cell(5, 5)));
    }

    public function testFinderHoldsCapital(): void
    {
        $capital = new Capital(new Cell(3, 3));
        self::assertFalse($capital->isFound());
        self::assertNull($capital->holderId());

        $capital->discover(bandId: 0, tick: 70, announceAt: 102);

        self::assertTrue($capital->isFound());
        self::assertSame([0, 70, 102, 0], [$capital->foundBy(), $capital->foundAt(), $capital->announceAt(), $capital->holderId()]);

        $this->expectException(\LogicException::class);
        $capital->discover(1, 80, 102);
    }

    public function testWorldLookups(): void
    {
        $world = (new WorldGenerator(new Balance()))->generate(SeededRandom::fromSeed(46));

        self::assertNull($world->villageAt($world->starts()[0]));
        self::assertSame($world->villages()[3], $world->villageAt($world->villages()[3]->cell()));
        self::assertEquals(
            OldTimersWords::about($world->villages()[0]->cell(), $world->capital()->cell()),
            $world->oldTimersWords($world->villages()[0]),
        );

        $this->expectException(\OutOfRangeException::class);
        $world->terrain(new Cell(0, 26));
    }
}
