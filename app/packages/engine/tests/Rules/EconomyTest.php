<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\Type\BeastAttacked;
use Poka\Engine\Event\Type\Hunted;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Rules\Economy\Hiring;
use Poka\Engine\Rules\Economy\Hunting;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\Rules\Economy\Selling;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\Village;
use Poka\Engine\World\World;

/** Правила 08–10: промысел, торг, наём. */
final class EconomyTest extends TestCase
{
    private EventLog $events;

    protected function setUp(): void
    {
        $this->events = new EventLog();
    }

    #[TestDox('Промысел: берут не больше, чем осталось в лесу и влезет в мешки')]
    public function testHuntTakesWhatFits(): void
    {
        $world = Scenario::world(['WF', 'FF'], furs: 5);
        $band = self::loaded(3, 24);
        $this->hunting($world, new ScriptedRandom(0.99))->hunt($band, 7);

        self::assertSame(25.5, $band->furs());
        self::assertSame(3.5, $world->forest()->left(new Cell(0, 0)));
        self::assertEquals([new Hunted(7, 0, new Cell(0, 0), 1.5, false)], $this->events->drain());
    }

    #[TestDox('Промысел: при 28 мехах в мешках на 30 взяли 1,5 — шаг сделан')]
    public function testHuntFillsBags(): void
    {
        $band = self::loaded(3, 28);
        $this->hunting(Scenario::world(['WF', 'FF']), new ScriptedRandom(0.99))->hunt($band, 7);

        self::assertSame(29.5, $band->furs());
    }

    #[TestDox('Лес с одним мехом: взяли 1, лес выбит, дружина это знает')]
    public function testLastFurEmptiesForest(): void
    {
        $world = Scenario::world(['WF', 'FF'], furs: 1);
        $band = self::loaded(4, 0);
        $this->hunting($world)->hunt($band, 7);

        self::assertSame(1.0, $band->furs());
        self::assertTrue($band->knowledge()->isDepleted(new Cell(0, 0)));
        self::assertSame(0, $world->forest()->lastHunter(new Cell(0, 0)));
        self::assertEquals([new Hunted(7, 0, new Cell(0, 0), 1.0, true)], $this->events->drain());
    }

    #[TestDox('Крупный зверь: 3 человека, 10 мехов, в лесу 20; случай 0,02 — вышел, взяли 1,5 + 6; 0,03 — не вышел')]
    public function testBeastComesWhileHunting(): void
    {
        $world = Scenario::world(['WF', 'FF'], furs: 20);
        $band = self::loaded(3, 10);
        $this->hunting($world, new ScriptedRandom(0.03))->hunt($band, 7);
        self::assertSame(11.5, $band->furs());

        $world = Scenario::world(['WF', 'FF'], furs: 20);
        $band = self::loaded(3, 10);
        $this->events->drain();
        $this->hunting($world, new ScriptedRandom(0.02, 0.5))->hunt($band, 7);
        self::assertSame(17.5, $band->furs());
        self::assertSame(12.5, $world->forest()->left(new Cell(0, 0)));
        self::assertSame([100.0, 100.0, 100.0], Scenario::healths($band));
        self::assertEquals(new BeastAttacked(7, 0, new Cell(0, 0), 6.0, false, []), $this->events->drain()[1]);
    }

    #[TestDox('Вышел зверь, бросок на рану 0,49 — один теряет U(20, 50); погиб последний — разгром')]
    public function testBeastMayMaul(): void
    {
        $band = self::loaded(3, 0);
        $this->hunting(Scenario::world(['WF', 'FF']), new ScriptedRandom(0.0, 0.49, 1, 0.0))->hunt($band, 8);
        self::assertSame([100.0, 80.0, 100.0], Scenario::healths($band));
        self::assertEquals(new BeastAttacked(8, 0, new Cell(0, 0), 6.0, true, []), $this->events->drain()[1]);

        $lone = Scenario::band(new Cell(0, 0), 15);
        $this->hunting(Scenario::world(['WF', 'FF']), new ScriptedRandom(0.0, 0.0, 0, 0.0))->hunt($lone, 9);
        self::assertTrue($lone->isEmpty());
        self::assertSame([EventType::Hunted, EventType::BeastAttacked, EventType::Wiped], array_map(static fn ($e) => $e->type(), $this->events->drain()));
    }

    #[TestDox('Торг: 30 мехов на торге — 105,5, в деревне — 52,75; после 72 проданных 10 мехов — 16')]
    public function testSellingLowersPrice(): void
    {
        self::assertEqualsWithDelta(105.5, $this->sell(new Village(new Cell(0, 0), 'Торг', true), 30), 1e-9);
        self::assertEqualsWithDelta(52.75, $this->sell(new Village(new Cell(0, 0), 'Село', false), 30), 1e-9);

        $market = new Village(new Cell(0, 0), 'Торг', true);
        $market->recordSale(72);
        self::assertEqualsWithDelta(16.0, $this->sell($market, 10), 1e-9);
    }

    #[TestDox('Торг: из 12,7 мехов продают 12, остаётся 0,7')]
    public function testSellingKeepsFraction(): void
    {
        $band = self::loaded(3, 12.7);
        $village = new Village(new Cell(0, 0), 'Торг', true);
        (new Selling(new Market(new Balance()), $this->events))->sell($band, $village, 1);

        self::assertEqualsWithDelta(0.7, $band->furs(), 1e-9);
        self::assertSame(12.0, $village->soldToday());
    }

    #[TestDox('Наём: второй за день в селе — вдвое дороже; не хватает на цену и 10 — не нанимают')]
    public function testHiringGetsDearer(): void
    {
        $world = Scenario::world(['VF', 'FF']);
        $hiring = new Hiring(new Balance(), $world, new Newcomers(SeededRandom::fromSeed(1)), $this->events);
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);
        $band->changeSilver(300);

        $hiring->hire($band, 1);
        $hiring->hire($band, 2);
        self::assertSame([5, 150.0], [$band->size(), $band->silver()]);
        self::assertSame(160.0, $hiring->silverNeeded($band), 'третий — за 150 и ещё 10');

        $hiring->hire($band, 3);
        self::assertSame([5, 150.0], [$band->size(), $band->silver()], 'свободно 125 < 160');
        self::assertSame(2, $world->villageAt(new Cell(0, 0))?->hiredToday());
    }

    private function sell(Village $village, float $furs): float
    {
        $band = self::loaded(3, $furs);
        (new Selling(new Market(new Balance()), $this->events))->sell($band, $village, 1);

        return $band->silver();
    }

    private function hunting(World $world, ?ScriptedRandom $random = null): Hunting
    {
        return new Hunting(new Balance(), $world, $random ?? new ScriptedRandom(), new Wipe(new Balance(), $world->capital(), $this->events), $this->events);
    }

    private static function loaded(int $people, float $furs): Band
    {
        $band = Scenario::band(new Cell(0, 0), ...array_fill(0, $people, 100.0));
        $band->changeFurs($furs);

        return $band;
    }
}
