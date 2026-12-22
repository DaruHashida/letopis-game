<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Engine;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\CellSigns;
use Poka\Engine\Band\GlorySource;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Event\Type\Announced;
use Poka\Engine\Event\Type\HintSpoken;
use Poka\Engine\Event\Type\MytDay;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\InvalidOrder;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Rules\Economy\MytCollector;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\OldTimersWords;
use Poka\Engine\World\Terrain;

/** Правила 02, 17 и 22: порядок тика, мыт, итог сезона. */
final class GameTest extends TestCase
{
    #[TestDox('Сид 46: четырнадцать суток без наказов проходят, журнал не пуст')]
    public function testSeasonRunsToTheEnd(): void
    {
        $game = SeasonBuilder::build(new Balance(), 46);
        $events = $game->advanceTo(10_000);

        self::assertTrue($game->isOver());
        self::assertSame(2016, $game->clock()->tick());
        self::assertNotEmpty($events);
        self::assertSame([], $game->advanceTo(10_000));
    }

    #[TestDox('Журнал тиков: по строке на дружину в конце тика — занятие, куда разведывают, правило воеводы и шаг наказа')]
    public function testTraceRecordsEveryBandEveryTick(): void
    {
        $world = Scenario::world(array_fill(0, 5, 'WFFFFFFFFFFF'));
        $band = Scenario::band(new Cell(0, 0), 100, 100);
        foreach ([[0, 0, Terrain::Forest], [1, 0, Terrain::Field], [0, 1, Terrain::Field], [1, 1, Terrain::Field]] as [$x, $y, $terrain]) {
            $band->knowledge()->learnTerrain(new Cell($x, $y), $terrain, 0);
        }
        $band->knowledge()->visit(new Cell(0, 0), new CellSigns(false, false, false));
        $game = Arena::game($world, [$band], tick: 0);
        $game->submitOrder(0, new Order(Nrav::Quiet, [
            new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt, Deadline::Morning),
            new OrderStep(StepTarget::side(Side::East), Action::Explore),
        ]));
        $game->advanceTo(70);
        $trace = $game->drainTrace();

        self::assertCount(70, $trace);
        self::assertEquals(new BandTrace(0, 0, Activity::Hunting, null, new Cell(0, 0), ['А', 'Б'], false, true, Motive::Order, 0), $trace[0]);
        $first = array_key_first(array_filter($trace, static fn (BandTrace $row): bool => Activity::Exploring === $row->activity));
        self::assertNotNull($first);
        $scouting = $trace[$first];
        self::assertSame([Side::East, Motive::Order, 1], [$scouting->scouting, $scouting->motive, $scouting->step]);
        self::assertNull(($trace[$first + 1] ?? null)?->motive, 'в пути не решают');
        self::assertSame([], $game->drainTrace(), 'забранное не повторяется');
    }

    #[TestDox('Наказ вступает в силу в 21:00; не отдали нового — вчерашний начинается заново')]
    public function testOrderTakesEffectAtEvening(): void
    {
        $world = Scenario::world(['WFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100);
        Arena::knowAll($band, $world);
        $game = Arena::game($world, [$band], tick: 140);
        $game->submitOrder(0, new Order(Nrav::Bold, [new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt)]));
        $game->advanceTo(144);
        self::assertNull($band->plan());

        $game->advanceTo(145);
        self::assertSame(Nrav::Bold, $band->nrav());
        self::assertSame(144, self::startOf($band));
        $game->advanceTo(289);
        self::assertSame(288, self::startOf($band));
    }

    #[TestDox('Игрок, что не отдал ни одного наказа, в первый вечер идёт в ближний лес промышлять, потом в ближнюю деревню продавать; нрав твёрдо')]
    public function testFirstOrderWithoutOwn(): void
    {
        $world = Scenario::world(['FFFVF', 'FWFFF', 'FFFFF', 'WFFFV', 'FFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100);
        Arena::knowAll($band, $world);
        Arena::game($world, [$band], tick: 0)->advanceTo(1);

        self::assertEquals(new Order(Nrav::Firm, [
            new OrderStep(StepTarget::place(new Cell(1, 1)), Action::Hunt),
            new OrderStep(StepTarget::place(new Cell(3, 0)), Action::Sell),
        ]), $band->plan()?->order);
    }

    #[TestDox('Ни леса, ни деревни дружина игрока не знает — первого наказа нет, стоит')]
    public function testNoFirstOrderWithoutKnownPlaces(): void
    {
        $world = Scenario::world(['FFFVF', 'FWFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(4, 4), 100);
        Arena::game($world, [$band], tick: 0)->advanceTo(1);

        self::assertNull($band->plan());
    }

    #[TestDox('Князья игроков носят свои имена, у ботов и пустых мест — из списка')]
    public function testPlayerPrinces(): void
    {
        $game = SeasonBuilder::build(new Balance(), 46, princes: [2 => 'Всеволод']);

        self::assertSame(['Федор', 'Петр', 'Всеволод', 'Ждан'], array_map(static fn (Band $band): string => $band->prince(), \array_slice($game->bands(), 0, 4)));
    }

    #[TestDox('Игрок взял имя бота — бот берёт первое имя из списка, которого нет ни у кого')]
    public function testBotYieldsPlayerName(): void
    {
        $game = SeasonBuilder::build(new Balance(), 46, princes: [3 => 'Федор', 5 => 'Борис']);

        self::assertSame(
            ['Ждан', 'Петр', 'Андрей', 'Федор', 'Ратмир', 'Борис', 'Глеб', 'Яромир'],
            array_map(static fn (Band $band): string => $band->prince(), $game->bands()),
        );
    }

    #[TestDox('Неверный наказ отвергают сразу, прежний ждущий остаётся')]
    public function testInvalidOrderIsRejected(): void
    {
        $world = Scenario::world(['WFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100);
        Arena::knowAll($band, $world);
        $game = Arena::game($world, [$band]);
        $hunt = new Order(Nrav::Bold, [new OrderStep(StepTarget::place(new Cell(0, 0)), Action::Hunt)]);
        $game->submitOrder(0, $hunt);

        try {
            $game->submitOrder(0, new Order(Nrav::Firm, [new OrderStep(StepTarget::capital(), Action::Take)]));
            self::fail('Столица не найдена, а наказ взять её принят.');
        } catch (InvalidOrder) {
            self::assertSame($hunt, $game->takeOrder(0));
        }
    }

    #[TestDox('В 20:00 застава с мытом за сутки ≥ 1 получает донесение; счётчик обнуляется')]
    public function testMytDayReport(): void
    {
        $world = Scenario::world(['VFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(1, 1), 100);
        $band->collectMyt(3.2);
        $game = Arena::game($world, [$band], tick: 137);
        self::assertEquals([new MytDay(137, 0, 3.2, new Cell(1, 1))], $game->advanceTo(138));
        self::assertSame(0.0, $band->mytToday());
    }

    #[TestDox('Мыт: две заставы у торга — каждой по 0,325; одна за сутки при m = 2 — 93,6 серебра и 28 славы')]
    public function testMyt(): void
    {
        $world = Scenario::world(['VFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $first = self::post(0, new Cell(1, 1));
        $second = self::post(1, new Cell(2, 0));
        $myt = new MytCollector(new Balance());
        $myt->collect($first, Arena::game($world, [$first, $second]));
        self::assertEqualsWithDelta(0.325, $first->silver(), 1e-9);

        $alone = self::post(0, new Cell(1, 1));
        $game = Arena::game($world, [$alone], tick: 460);
        for ($i = 0; $i < 144; ++$i) {
            $myt->collect($alone, $game);
        }
        self::assertEqualsWithDelta(93.6, $alone->silver(), 1e-9);
        self::assertSame(['мыт' => 28], $alone->glory()->bySource());
    }

    #[TestDox('Слова стариков на тике 498 — о ближнем к столице торге; при равной дали — по x, потом по y')]
    public function testHint(): void
    {
        $world = Scenario::world(['VFFFV', 'FFFFF', 'FFCFF', 'FFFFF', 'VFFFF']);
        $band = Scenario::band(new Cell(1, 1), 100);
        $events = Arena::game($world, [$band], tick: 498)->advanceTo(499);

        $hint = new HintSpoken(498, new Cell(0, 0), OldTimersWords::about(new Cell(0, 0), new Cell(2, 2)), 0);
        self::assertEquals($hint, $events[0]);
        self::assertTrue($band->knowledge()->heardWords(new Cell(0, 0)));
    }

    #[TestDox('Объявление: столицу узнают все дружины')]
    public function testAnnounce(): void
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFCFF', 'FFFFF', 'FFFFF']);
        $world->capital()->discover(1, 10, 34);
        $band = Scenario::band(new Cell(0, 0), 100);
        $events = Arena::game($world, [$band, Scenario::numberedBand(1, new Cell(2, 2), 100)], tick: 34)->advanceTo(35);

        self::assertEquals(new Announced(34, 1), $events[0]);
        self::assertTrue($band->knowledge()->capitalKnown());
        self::assertNull($world->capital()->announceAt());
    }

    #[TestDox('Итог: при найденной столице — по славе, потом по серебру; не найдена — по числу посещённых клеток')]
    public function testWinner(): void
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFCFF', 'FFFFF', 'FFFFF']);
        $first = Scenario::band(new Cell(0, 0), 100);
        $second = Scenario::numberedBand(1, new Cell(1, 0), 100);
        $first->glory()->earn(GlorySource::Victories, 1200);
        $second->glory()->earn(GlorySource::Victories, 1200);
        $first->changeSilver(40);
        $second->changeSilver(60);
        $second->knowledge()->visit(new Cell(1, 0), new CellSigns(false, false, false));
        $game = Arena::game($world, [$first, $second]);
        self::assertSame($second, $game->winner(), 'столица не найдена: у второй больше клеток');

        $first->glory()->earn(GlorySource::Victories, 1);
        $world->capital()->discover(1, 10, 34);
        self::assertSame($first, $game->winner(), 'столица найдена: у первой больше славы');
    }

    private static function startOf(Band $band): ?int
    {
        return $band->plan()?->startTick;
    }

    private static function post(int $id, Cell $at): Band
    {
        $band = Scenario::numberedBand($id, $at, 100);
        $band->busyWith(Activity::TollPost);

        return $band;
    }
}
