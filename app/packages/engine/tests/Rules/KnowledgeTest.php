<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\CellSigns;
use Poka\Engine\Band\PriceSeen;
use Poka\Engine\Band\Transit;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Gait;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\Rules\Knowledge\Visibility;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\Capital;
use Poka\Engine\World\DangerKind;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\Village;
use Poka\Engine\World\World;

/** Правило 07 и цена из правила 09. */
final class KnowledgeTest extends TestCase
{
    private const FIELD = ['FFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF'];

    #[TestDox('Вход открывает клетку и восемь соседей, у края карты — меньше')]
    public function testRevealsNeighbours(): void
    {
        self::assertSame(9, self::knownCells(self::reveal(self::FIELD, new Cell(2, 2))));
        self::assertSame(4, self::knownCells(self::reveal(self::FIELD, new Cell(0, 0))));
    }

    public function testVisitAndTimeAreRemembered(): void
    {
        $world = Scenario::world(self::FIELD);
        $band = self::reveal($world, new Cell(1, 1), tick: 5);
        $band->arrive(new Cell(2, 1));
        self::rule($world)->around($band, [$band], 20);

        $knowledge = $band->knowledge();
        self::assertTrue($knowledge->visited(new Cell(1, 1)) && $knowledge->visited(new Cell(2, 1)));
        self::assertFalse($knowledge->visited(new Cell(3, 1)));
        self::assertSame([5, 20, null], array_map($knowledge->learnedAt(...), [new Cell(2, 1), new Cell(3, 1), new Cell(4, 4)]));
    }

    #[TestDox('Столица видна за две клетки по диагонали, за три — нет')]
    public function testCapitalIsSeenFromAfar(): void
    {
        $rows = ['FFFFC', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF'];

        $near = self::reveal($rows, new Cell(2, 2))->knowledge();
        self::assertTrue($near->capitalKnown());
        self::assertSame(Terrain::Capital, $near->terrain(new Cell(4, 0)));
        self::assertFalse(self::reveal($rows, new Cell(1, 2))->knowledge()->capitalKnown());
    }

    public function testSigns(): void
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFFFF', 'FFFFR', 'FFFFF'], [[new Cell(1, 0), DangerKind::Wolves]]);

        self::assertEquals(new CellSigns(true, false, false), self::signs($world, new Cell(0, 1)));
        self::assertEquals(new CellSigns(false, true, false), self::signs($world, new Cell(3, 3)));
        self::assertEquals(new CellSigns(false, true, false), self::signs($world, new Cell(4, 3)), 'стоим на самой дороге');
        self::assertEquals(new CellSigns(false, false, false), self::signs($world, new Cell(2, 2)));
        self::assertEquals(new CellSigns(false, false, false), self::signs($world, new Cell(1, 0)), 'сама беда — не примета');
    }

    #[TestDox('Дым виден рядом, но не от засады, не от «тихо» и не от пустой дружины')]
    public function testSmoke(): void
    {
        $smoke = static function (?Band $other): bool {
            $world = Scenario::world(self::FIELD);
            $band = Scenario::band(new Cell(2, 2), 100);
            self::rule($world)->around($band, null === $other ? [$band] : [$band, $other], 0);

            return true === $band->knowledge()->signs(new Cell(2, 2))?->smoke;
        };
        $camp = static fn (): Band => Scenario::numberedBand(1, new Cell(3, 3), 100);

        self::assertTrue($smoke($camp()));
        self::assertFalse($smoke(null), 'свой дым не в счёт');
        self::assertFalse($smoke(Scenario::numberedBand(1, new Cell(4, 2), 100)));
        self::assertFalse($smoke(Scenario::numberedBand(1, new Cell(3, 3))));
        $ambush = $camp();
        $ambush->hide();
        self::assertFalse($smoke($ambush));
        $quiet = $camp();
        Scenario::nrav($quiet, Nrav::Quiet);
        self::assertFalse($smoke($quiet));
    }

    public function testKnowledgeKeepsItsMarks(): void
    {
        $knowledge = self::reveal(self::FIELD, new Cell(2, 2))->knowledge();
        self::assertFalse($knowledge->isDepleted(new Cell(1, 1)) || $knowledge->heardWords(new Cell(3, 3)));

        $knowledge->markDepleted(new Cell(1, 1));
        $knowledge->hearWords(new Cell(3, 3));

        self::assertTrue($knowledge->isDepleted(new Cell(1, 1)) && $knowledge->heardWords(new Cell(3, 3)));
    }

    public function testVillagePriceIsRemembered(): void
    {
        $band = self::reveal(['FFF', 'FVF', 'FFF'], new Cell(1, 1), tick: 7);

        self::assertEquals(new PriceSeen(7, 4.0), $band->knowledge()->priceSeen(new Cell(1, 1)));
        self::assertNull(self::reveal(['FFF', 'FVF', 'FFF'], new Cell(0, 0))->knowledge()->priceSeen(new Cell(1, 1)), 'издали цену не узнать');
    }

    public function testMarketPrice(): void
    {
        $market = new Market(new Balance());
        $price = static function (bool $isMarket, int $sold) use ($market): float {
            $village = new Village(new Cell(0, 0), 'Село', $isMarket);
            $village->recordSale($sold);

            return round($market->price($village), 9);
        };

        self::assertSame([4.0, 2.0, 2.0, 1.0], [$price(true, 0), $price(false, 0), $price(true, 60), $price(false, 60)]);
        self::assertSame([1.6, 1.6], [$price(true, 72), $price(true, 500)]);
    }

    public function testNeighboursSeeEachOther(): void
    {
        self::assertSame([0 => [1], 1 => [0]], self::look([new Cell(1, 1), new Cell(2, 2)]));
        self::assertSame([0 => [], 1 => []], self::look([new Cell(1, 1), new Cell(3, 1)]));
    }

    #[TestDox('Стены столицы закрывают вид в обе стороны, внутри все видят друг друга')]
    public function testCapitalWallsHide(): void
    {
        $capital = new Cell(5, 5);

        self::assertSame([0 => [], 1 => []], self::look([$capital, new Cell(5, 6)]));
        self::assertSame([0 => [], 1 => []], self::look([new Cell(5, 6), $capital]));
        self::assertSame([0 => [1], 1 => [0]], self::look([$capital, $capital]));
    }

    public function testAmbushIsInvisibleButSees(): void
    {
        self::assertSame([0 => [], 1 => [0]], self::look([new Cell(1, 1), new Cell(1, 2)], static fn (Band $b) => $b->hide()));
    }

    #[TestDox('Ударила из засады — видна')]
    public function testAmbushEnds(): void
    {
        $strike = static function (Band $band): void {
            $band->hide();
            $band->comeOut();
        };

        self::assertSame([0 => [1], 1 => [0]], self::look([new Cell(1, 1), new Cell(1, 2)], $strike));
    }

    public function testTravellersAndEmptyBandsAreAbsent(): void
    {
        $leave = static fn (Band $band) => $band->setOut(Transit::step(new Cell(1, 3), Terrain::Field, Gait::Normal));

        self::assertSame([0 => []], self::look([new Cell(1, 1), new Cell(1, 2)], $leave));
        self::assertSame([0 => []], self::look([new Cell(1, 1), new Cell(1, 2)], static fn (Band $b) => $b->replacePeople([])));
    }

    #[TestDox('Скрытно вошедшего замечают с шансом 0,5; кто уже стоит — виден')]
    public function testStealth(): void
    {
        $quiet = static fn (Band $band) => Scenario::nrav($band, Nrav::Quiet);
        $cells = [new Cell(1, 1), new Cell(1, 2)];

        self::assertSame([0 => [1], 1 => [0]], self::look($cells, $quiet, [1], new ScriptedRandom(0.5)));
        self::assertSame([0 => [], 1 => [0]], self::look($cells, $quiet, [1], new ScriptedRandom(0.51)));
        self::assertSame([0 => [1], 1 => [0]], self::look($cells, $quiet, [0]));

        $random = SeededRandom::fromSeed(1);
        $noticed = 0;
        for ($i = 0; $i < 1000; ++$i) {
            $noticed += \count(self::look($cells, $quiet, [1], $random)[0]);
        }
        self::assertEqualsWithDelta(500, $noticed, 50);
    }

    /** @param World|list<string> $world */
    private static function reveal(World|array $world, Cell $at, int $tick = 0): Band
    {
        $band = Scenario::band($at, 100);
        self::rule(\is_array($world) ? Scenario::world($world) : $world)->around($band, [$band], $tick);

        return $band;
    }

    private static function signs(World $world, Cell $at): ?CellSigns
    {
        return self::reveal($world, $at)->knowledge()->signs($at);
    }

    private static function rule(World $world): Reveal
    {
        $balance = new Balance();

        return new Reveal($balance, $world, new Market($balance));
    }

    private static function knownCells(Band $band): int
    {
        $known = 0;
        for ($x = 0; $x < 5; ++$x) {
            for ($y = 0; $y < 5; ++$y) {
                $known += null === $band->knowledge()->terrain(new Cell($x, $y)) ? 0 : 1;
            }
        }

        return $known;
    }

    /**
     * @param list<Cell>                  $cells   где стоят дружины
     * @param (callable(Band): void)|null $prepare что сделать с последней из них
     * @param list<int>                   $arrived
     *
     * @return array<int, list<int>> кто кого видит, по id
     */
    private static function look(array $cells, ?callable $prepare = null, array $arrived = [], SeededRandom|ScriptedRandom $random = new ScriptedRandom()): array
    {
        $bands = [];
        foreach ($cells as $id => $cell) {
            $bands[] = Scenario::numberedBand($id, $cell, 100);
        }
        if (null !== $prepare) {
            $prepare($bands[\count($bands) - 1]);
        }

        return (new Visibility(new Balance(), new Capital(new Cell(5, 5)), $random))->look($bands, $arrived);
    }
}
