<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Decision;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Grudge;
use Poka\Engine\Band\Transit;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Type\BattleFought;
use Poka\Engine\Event\Type\NoHire;
use Poka\Engine\Event\Type\ShySkipped;
use Poka\Engine\Event\Type\StepChanged;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Gait;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepStatus;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\World;

/** Правила 04, 05 и 16: шаги наказа по кругу, что воевода делает сам, засада. */
final class VoevodaTest extends TestCase
{
    private const MAP = ['WFVFF', 'FFFFF', 'FFWFF', 'FFFFF', 'FFFFF'];

    #[TestDox('Мешки полны — шаг промысла сделан, следующий шаг: идут продавать')]
    public function testFullBagsFinishHunting(): void
    {
        [$world, $band] = $this->band(new Cell(0, 0), 100, 100, 100);
        $band->changeFurs(28.5);
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt), new OrderStep(StepTarget::place(new Cell(2, 0)), Action::Sell));
        $events = Arena::tick(Arena::game($world, [$band]));

        self::assertEquals(new StepChanged(1, 0, 0, StepStatus::Done), $events[0]);
        self::assertSame(Activity::FollowingOrder, $band->activity());
        self::assertEquals(new Cell(1, 0), $band->transit()?->to);
    }

    #[TestDox('Шагам нечего делать — на следующем тике план снова с первого шага')]
    public function testPlanWrapsAround(): void
    {
        [$world, $band] = $this->band(new Cell(0, 0), 100, 100, 100);
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt, Deadline::Morning), new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Ambush, Deadline::Morning));
        $game = Arena::game($world, [$band], tick: 66);
        Arena::tick($game);
        self::assertSame(Activity::Standing, $band->activity(), 'оба срока прошли');
        self::assertSame(2, $band->plan()?->index());
    }

    #[TestDox('«Продать и нанять» без мехов в селе, где сегодня уже наняли троих, — `no_hire` раз в сутки и «не вышло»')]
    public function testNoHireWhenVillageIsEmpty(): void
    {
        [$world, $band] = $this->band(new Cell(2, 0), 100, 100, 100);
        $band->changeSilver(400);
        $village = $world->villageAt(new Cell(2, 0));
        for ($i = 0; $i < 3; ++$i) {
            $village?->recordHire();
        }
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(2, 0)), Action::SellAndHire, count: 2));
        $game = Arena::game($world, [$band]);
        $events = [...Arena::tick($game), ...Arena::tick($game)];

        self::assertEquals([new NoHire(1, 0, new Cell(2, 0)), new StepChanged(1, 0, 0, StepStatus::Stuck)], $events);
    }

    #[TestDox('Шаг к лесу рядом с тем, от кого ушли 20 тиков назад, пропущен; через 37 тиков — выполняется')]
    public function testShyStepIsSkipped(): void
    {
        [$world, $band] = $this->band(new Cell(0, 4), 100);
        $other = Scenario::numberedBand(1, new Cell(3, 2), 100);
        $band->memory()->holdGrudge(new Grudge(1, 80));
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(2, 2)), Action::Hunt));
        $events = Arena::tick(Arena::game($world, [$band, $other], tick: 100));
        self::assertEquals(new ShySkipped(100, 0, new Cell(2, 2), 1), $events[0]);
        self::assertFalse($band->isMoving());

        Arena::tick(Arena::game($world, [$band, $other], tick: 117));
        self::assertTrue($band->isMoving());
    }

    #[TestDox('Среднее здоровье 35, деньги есть — идут в деревню лечиться, а не промышляют')]
    public function testWoundedGoHeal(): void
    {
        [$world, $band] = $this->band(new Cell(0, 0), 35, 35);
        $band->changeSilver(30);
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt));
        Arena::tick(Arena::game($world, [$band]));

        self::assertSame(Activity::ToHealing, $band->activity());
    }

    #[TestDox('Среднее 35, свободного серебра 2 при 4 людях — лечиться не на что, идёт шаг')]
    public function testNoMoneyNoHealing(): void
    {
        [$world, $band] = $this->band(new Cell(0, 0), 35, 35, 35, 35);
        $band->changeSilver(22);
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt));
        Arena::tick(Arena::game($world, [$band]));

        self::assertSame(Activity::Hunting, $band->activity());
    }

    #[TestDox('Держатель с ранеными лечится в городе и из него не выходит')]
    public function testWoundedHolderHealsInCity(): void
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFCFF', 'FFFFF', 'FFFFF']);
        $world->capital()->discover(0, 0, 1_000_000);
        $band = Scenario::band(new Cell(2, 2), 35, 35);
        $band->changeSilver(30);
        Arena::order($band, 0, Nrav::Firm, new OrderStep(StepTarget::capital(), Action::Hold));
        Arena::tick(Arena::game($world, [$band]));

        self::assertSame(Activity::Healing, $band->activity());
        self::assertSame([55.0, 55.0], Scenario::healths($band));
    }

    #[TestDox('После засеки 18 тиков подряд — «выбирается из беды», нрав не срабатывает')]
    public function testStuckBandWaits(): void
    {
        [$world, $band] = $this->band(new Cell(0, 0), 100);
        $band->getStuck(19);
        Scenario::nrav($band, Nrav::Quiet);
        $strong = Scenario::numberedBand(1, new Cell(1, 0), 100, 100, 100);
        $game = Arena::game($world, [$band, $strong]);
        for ($tick = 1; $tick < 19; ++$tick) {
            Arena::tick($game);
            self::assertSame(Activity::Stuck, $band->activity(), "тик $tick");
        }
        Arena::tick($game);
        self::assertSame(Activity::Fleeing, $band->activity());
    }

    #[TestDox('Засада села в тике 10: кто вошёл рядом в тике 10, того не бьёт; вошедшего в тике 11 — бьёт')]
    public function testAmbushStrikesFromNextTick(): void
    {
        [$world, $ambusher] = $this->band(new Cell(2, 2), 100, 100);
        Arena::order($ambusher, 0, Nrav::Firm, new OrderStep(StepTarget::place(new Cell(2, 2)), Action::Ambush));
        $first = self::passer(1, new Cell(3, 2), $world);
        $second = self::passer(2, new Cell(1, 2), $world);
        $second->setOut(self::transit(new Cell(1, 2), $world, 2));
        $game = Arena::game($world, [$ambusher, $first, $second], tick: 10);

        self::assertSame([], self::battles(Arena::tick($game)));
        self::assertTrue($ambusher->isHidden());
        $battles = self::battles(Arena::tick($game));
        self::assertSame([[0, 2, AttackMode::Ambush]], array_map(static fn (BattleFought $b): array => [$b->attackerId, $b->defenderId, $b->mode], $battles));
    }

    /** @return array{World, Band} */
    private function band(Cell $at, float ...$healths): array
    {
        $world = Scenario::world(self::MAP);
        $band = Scenario::band($at, ...$healths);
        Arena::knowAll($band, $world);

        return [$world, $band];
    }

    /** Входит в клетку в ближайшем тике. */
    private static function passer(int $id, Cell $to, World $world): Band
    {
        $band = Scenario::numberedBand($id, $to->shifted(0, 1), 100);
        $band->setOut(self::transit($to, $world, 1));

        return $band;
    }

    /** Переход, которому осталось $left тиков. */
    private static function transit(Cell $to, World $world, int $left): Transit
    {
        $transit = Transit::step($to, $world->terrain($to), Gait::Normal);
        while ($transit->ticksLeft > $left) {
            $transit = $transit->advance();
        }

        return $transit;
    }

    /**
     * @param list<GameEvent> $events
     *
     * @return list<BattleFought>
     */
    private static function battles(array $events): array
    {
        return array_values(array_filter($events, static fn (GameEvent $e): bool => $e instanceof BattleFought));
    }
}
