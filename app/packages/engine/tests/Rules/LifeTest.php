<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\GlorySource;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Band\Person;
use Poka\Engine\Band\Transit;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Deserted;
use Poka\Engine\Event\Type\Out;
use Poka\Engine\Event\Type\Respawned;
use Poka\Engine\Event\Type\Wiped;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Gait;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\Rules\Life\Muster;
use Poka\Engine\Rules\Life\Respawn;
use Poka\Engine\Rules\Life\Upkeep;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Life\WipeReason;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\Capital;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\WorldGenerator;

/** Правило 03. */
final class LifeTest extends TestCase
{
    private EventLog $events;
    private Capital $capital;
    private Wipe $wipe;
    private Upkeep $upkeep;
    private Respawn $respawn;

    protected function setUp(): void
    {
        $balance = new Balance();
        $this->events = new EventLog();
        $this->capital = new Capital(new Cell(9, 9));
        $this->wipe = new Wipe($balance, $this->capital, $this->events);
        $this->upkeep = new Upkeep($balance, $this->wipe, $this->events);
        $this->respawn = new Respawn($balance, new Newcomers(SeededRandom::fromSeed(1)), $this->events);
    }

    public function testMuster(): void
    {
        $balance = Balance::forPlayers(16);
        $random = SeededRandom::fromSeed(1);
        $world = (new WorldGenerator($balance))->generate($random);
        $bands = (new Muster($balance, new Newcomers($random), new Reveal($balance, $world, new Market($balance))))->gather($world);

        self::assertCount(16, array_unique(array_map(static fn (Band $band): string => $band->prince(), $bands)));
        foreach ($bands as $id => $band) {
            self::assertSame([100.0, 100.0, 100.0], Scenario::healths($band));
            self::assertSame([$id, 45.0, 0.0], [$band->id(), $band->silver(), $band->furs()]);
            self::assertEquals($world->starts()[$id], $band->pos());
            self::assertTrue($band->knowledge()->visited($band->pos()));
        }
    }

    public function testNamesRepeatOnlyWhenListRunsOut(): void
    {
        $newcomers = new Newcomers(SeededRandom::fromSeed(1));
        $names = [];
        for ($i = 0; $i < 49; ++$i) {
            $names[] = $newcomers->next()->name();
        }

        self::assertCount(49, array_unique($names));
        self::assertContains($newcomers->next()->name(), $names);
    }

    public function testPaidUpkeep(): void
    {
        $band = self::band(15, 100, 100, 100);
        $band->failUpkeep();
        $band->changeSilver(16);

        $this->upkeep->collect($band, 144);

        self::assertSame([1.0, 0], [$band->silver(), $band->unpaidDays()]);
        self::assertSame([], $this->events->drain());
    }

    #[TestDox('Серебра ровно на жалованье — хватает')]
    public function testExactUpkeep(): void
    {
        $band = self::band(15, 100, 100, 100);

        $this->upkeep->collect($band, 144);

        self::assertSame([3, 0.0, 0], [$band->size(), $band->silver(), $band->unpaidDays()]);
    }

    #[TestDox('Недостача 7 — это двое: неполное жалованье тоже не жалованье')]
    public function testPartlyPaidPersonDeserts(): void
    {
        $band = self::band(13, 100, 90, 80, 70);

        $this->upkeep->collect($band, 144);

        self::assertSame([90.0, 100.0], Scenario::healths($band));
    }

    #[TestDox('4 человека, 15 серебра: уходит один, самый слабый')]
    public function testWeakestDeserts(): void
    {
        $band = self::band(15, 90, 100, 40, 60);

        $this->upkeep->collect($band, 144);

        self::assertSame([60.0, 90.0, 100.0], Scenario::healths($band));
        self::assertSame(0.0, $band->silver());
        self::assertEquals([new Deserted(144, 0, ['В'])], $this->events->drain());
    }

    #[TestDox('При равном здоровье уходят по имени; в первый неоплаченный вечер один остаётся')]
    public function testOneStaysFirstEvening(): void
    {
        $band = self::band(0, 80, 80, 80);

        $this->upkeep->collect($band, 144);

        self::assertSame('В', $band->people()[0]->name());
        self::assertEquals([new Deserted(144, 0, ['А', 'Б'])], $this->events->drain());
    }

    #[TestDox('Один человек в первый неоплаченный вечер остаётся, во второй дружина распадается')]
    public function testSecondUnpaidEvening(): void
    {
        $band = self::band(0, 80);

        $this->upkeep->collect($band, 144);
        self::assertSame(1, $band->size());
        self::assertSame([], $this->events->drain());
        $this->upkeep->collect($band, 288);

        self::assertTrue($band->isEmpty());
        self::assertEquals([new Wiped(288, 0, null, WipeReason::FellApart, ['А'])], $this->events->drain());
    }

    public function testWipeTakesEverythingButKnowledge(): void
    {
        $band = self::band(30, 10);
        $band->changeFurs(12);
        $band->glory()->earn(GlorySource::Victories, 300);
        $band->glory()->earn(GlorySource::Discovery, 1);
        $band->hide();
        $band->setOut(Transit::step(new Cell(1, 2), Terrain::Field, Gait::Normal));
        $band->knowledge()->markDanger(new Cell(5, 5));
        $this->capital->discover(0, 10, 66);

        $this->wipe->apply($band, 50, WipeReason::Beaten, by: 4);

        self::assertSame([0, 0.0, 0.0, 150], [$band->size(), $band->furs(), $band->silver(), $band->glory()->total()]);
        self::assertFalse($band->isHidden());
        self::assertFalse($band->isMoving());
        self::assertNull($this->capital->holderId());
        self::assertTrue($this->capital->isFound());
        self::assertTrue($band->knowledge()->isKnownDanger(new Cell(5, 5)));
        self::assertEquals([new Wiped(50, 0, 4, WipeReason::Beaten, ['А'])], $this->events->drain());
    }

    public function testOthersKeepCapital(): void
    {
        $this->capital->discover(7, 10, 66);

        $this->wipe->apply(self::band(0, 10), 50, WipeReason::Beaten);

        self::assertSame(7, $this->capital->holderId());
    }

    public function testRespawn(): void
    {
        $band = self::band(0, 10);
        $band->arrive(new Cell(4, 4));
        $this->wipe->apply($band, 50, WipeReason::Beaten);
        $this->events->drain();

        $this->respawn->apply($band, 144);
        $this->respawn->apply($band, 144);

        self::assertSame([100.0, 100.0], Scenario::healths($band));
        self::assertEquals(new Cell(1, 1), $band->pos());
        self::assertNull($band->prev());
        self::assertEquals([new Respawned(144, 0)], $this->events->drain(), 'второй раз подряд не возрождаются');
    }

    #[TestDox('Возрождённая не платит в первые 21:00, а в следующие платит')]
    public function testGraceEvening(): void
    {
        $band = self::band(0, 10);
        $this->wipe->apply($band, 50, WipeReason::Beaten);
        $this->upkeep->collect($band, 144);
        $this->respawn->apply($band, 144);
        $band->changeSilver(12);

        $this->upkeep->collect($band, 288);
        self::assertSame(12.0, $band->silver());
        $this->upkeep->collect($band, 432);
        self::assertSame(2.0, $band->silver());
    }

    public function testSecondWipeIsFinal(): void
    {
        $band = self::band(0, 10);
        $this->wipe->apply($band, 50, WipeReason::Beaten);
        $this->respawn->apply($band, 144);
        $this->events->drain();

        $names = array_map(static fn (Person $person): string => $person->name(), $band->people());
        $this->wipe->apply($band, 200, WipeReason::Beaten, by: 2);
        $this->respawn->apply($band, 288);

        self::assertTrue($band->isOut());
        self::assertTrue($band->isEmpty());
        self::assertEquals([new Out(200, 0, 2, WipeReason::Beaten, $names)], $this->events->drain());
    }

    private static function band(float $silver, float ...$healths): Band
    {
        $band = Scenario::band(new Cell(1, 1), ...$healths);
        $band->changeSilver($silver);

        return $band;
    }
}
