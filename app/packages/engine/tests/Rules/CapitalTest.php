<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Type\BattleFought;
use Poka\Engine\Event\Type\CapitalFound;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Rules\Capital\Discovery;
use Poka\Engine\Rules\Capital\RoadPosts;
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\Route;
use Poka\Engine\World\World;

/** Правила 20–21: столица, посты, блокада, стены, осада. */
final class CapitalTest extends TestCase
{
    private const MAP = [
        'FFFFFFFFF',
        'FFFFRFFFF',
        'FFFFRFFFF',
        'FFFFRFFFF',
        'FRRRCRRRF',
        'FRFFFFFFF',
        'FRFFFFFFF',
        'FRFFFFFFF',
        'FFFFFFFFF',
    ];

    #[TestDox('Первая дружина в столице на тике 500: +600 славы, держатель, объявление в 14:00')]
    public function testDiscovery(): void
    {
        $world = self::world();
        $events = new EventLog();
        $band = Scenario::band(new Cell(4, 4), 100);
        (new Discovery(new Balance(), $world->capital(), $events))->enter($band, 500);

        self::assertSame([600, 0, 500], [$band->glory()->total(), $world->capital()->holderId(), $world->capital()->foundAt()]);
        self::assertSame(534, $world->capital()->announceAt());
        self::assertEquals([new CapitalFound(500, 0, new Cell(4, 4))], $events->drain());
    }

    #[TestDox('Держатель один, пятый день (m = 2), 10 тиков: +20 славы, +5 серебра')]
    public function testHolderAlone(): void
    {
        [$game, $holder] = $this->holding(tick: 460);
        $game->advanceTo(470);

        self::assertSame(20, $holder->glory()->total());
        self::assertEqualsWithDelta(5.0, $holder->silver(), 1e-9);
    }

    #[TestDox('Держатель и две заставы на одной дороге: доли 2 : 1 : 1, дань — две доли каждой заставе; блокады нет')]
    public function testPostsShare(): void
    {
        [$game, $holder, $posts] = $this->holding(posts: [new Cell(1, 4), new Cell(2, 4)]);
        $game->advanceTo(5);

        self::assertFalse($game->world()->capital()->isBlockaded());
        self::assertSame([2, 1, 1], [$holder->glory()->total(), $posts[0]->glory()->total(), $posts[1]->glory()->total()]);
        self::assertEqualsWithDelta(4 / 6, $holder->silver(), 1e-9);
        self::assertEqualsWithDelta(4 / 6, $posts[0]->silver(), 1e-9);
    }

    #[TestDox('Заставы на двух дорогах — блокада: держатель голодает, без дани и славы; заставам по 0,25 серебра и m/4 славы')]
    public function testBlockade(): void
    {
        [$game, $holder, $posts] = $this->holding(posts: [new Cell(1, 4), new Cell(7, 4)]);
        $events = $game->advanceTo(5);

        self::assertTrue($game->world()->capital()->isBlockaded());
        self::assertContains(EventType::BlockadeChanged, self::types($events));
        self::assertSame([0, 1], [$holder->glory()->total(), $posts[0]->glory()->total()]);
        self::assertSame([0.0, 1.0], [$holder->silver(), $posts[1]->silver()]);
        self::assertSame([98.0], Scenario::healths($holder));
    }

    #[TestDox('Одна застава на развилке, где сходятся две трассы, — блокада; две на одной трассе — нет')]
    public function testForkCountsForBothRoads(): void
    {
        $fork = new Route(new Cell(1, 8), [new Cell(1, 7), new Cell(1, 6), new Cell(1, 5), new Cell(1, 4), new Cell(2, 4), new Cell(3, 4)]);
        $world = self::world($fork);
        $posts = new RoadPosts(new Balance(mapSize: 9), $world);

        self::assertTrue($posts->blockade([Scenario::band(new Cell(1, 4), 100)]));
        self::assertFalse($posts->blockade([Scenario::band(new Cell(1, 5), 100), Scenario::band(new Cell(1, 6), 100)]));
    }

    #[TestDox('Держатель-тройка нанимает одного в сутки; вчетвером — не нанимает')]
    public function testHolderHires(): void
    {
        [$game, $holder] = $this->holding(healths: [100, 100, 100], silver: 85);
        $events = $game->advanceTo(10);

        self::assertSame(4, $holder->size());
        self::assertSame(1, \count(array_filter($events, static fn (GameEvent $e): bool => EventType::Hired === $e->type())));
        self::assertEqualsWithDelta(35.0 + 9 * 0.5, $holder->silver(), 1e-9);
    }

    #[TestDox('Богатый держатель: в первый тик −40, 18 тиков работы, после 18-го стены 1; новый наказ в 21:00 работу не прерывает')]
    public function testWalls(): void
    {
        [$game, $holder] = $this->holding(tick: 130, healths: [100, 100, 100, 100], silver: 110);
        $game->advanceTo(131);
        self::assertSame(17, $holder->wallWork());
        self::assertEqualsWithDelta(110 - 40 + 0.5, $holder->silver(), 1e-9);

        Arena::order($holder, 144, Nrav::Firm, new OrderStep(StepTarget::capital(), Action::Hold));
        $events = $game->advanceTo(148);

        self::assertSame(1, $game->world()->capital()->walls());
        self::assertNull($holder->wallWork());
        self::assertContains(EventType::WallsRaised, self::types($events));
    }

    #[TestDox('Сколько нужно на штурм: держатель 3,0 без стен — 3,3; со стеной — 4,05')]
    public function testWallFactor(): void
    {
        $world = self::world();
        $siege = new Siege(new Balance(), $world);
        self::assertEqualsWithDelta(3.3, 3.0 * $siege->wallFactor(), 1e-9);
        $world->capital()->raiseWalls(1);
        self::assertEqualsWithDelta(4.05, 3.0 * $siege->wallFactor(), 1e-9);
    }

    #[TestDox('Осада в силе 10 тиков: каждому осаждающему −0,5 за тик от холода, держателю — от голода, само не заживает')]
    public function testSiegeHungerAndCold(): void
    {
        // Со стеной осаждающий 1,05 и не штурмует держателя 1,2, и вылазки на него нет.
        [$game, $holder, , $besiegers] = $this->holding(tick: 20, healths: [60, 60], besiegers: [[50, 55]], walls: 1);
        $game->advanceTo(30);

        self::assertTrue($game->world()->capital()->isBesieged());
        self::assertSame([[55.0, 55.0], [45.0, 50.0]], [Scenario::healths($holder), Scenario::healths($besiegers[0])]);
    }

    #[TestDox('Вылазка: держатель 4,0 бьёт самого слабого из осаждающих — 1,5, а не 2,0')]
    public function testSortie(): void
    {
        [$game, , , $besiegers] = $this->holding(tick: 20, healths: [100, 100, 100, 100], besiegers: [[100, 50], [100, 100]]);
        $events = array_values(array_filter($game->advanceTo(22), static fn (GameEvent $e): bool => $e instanceof BattleFought));

        self::assertSame([AttackMode::Sortie, $besiegers[0]->id()], [$events[0]->mode, $events[0]->defenderId]);
    }

    #[TestDox('Держатель 2,0, осаждающий 1,8: вылазки нет (2,0 < 2,16)')]
    public function testNoSortieOnEqual(): void
    {
        [$game] = $this->holding(tick: 20, healths: [100, 100], besiegers: [[100, 80]], walls: 1);

        self::assertNotContains(EventType::BattleFought, self::types($game->advanceTo(22)));
        self::assertTrue($game->world()->capital()->isBesieged());
    }

    #[TestDox('Поджог: на 72-м тике непрерывной осады стены − 1')]
    public function testWallsBurn(): void
    {
        [$game] = $this->holding(tick: 1, healths: [100, 100], besiegers: [[100, 100]], walls: 1);
        $events = $game->advanceTo(73);

        self::assertSame([72], array_map(static fn (GameEvent $e): int => $e->tick(), array_values(array_filter($events, static fn (GameEvent $e): bool => EventType::WallsBurned === $e->type()))));
        self::assertSame(0, $game->world()->capital()->walls());
    }

    /**
     * Держатель в столице с наказом «держать», заставы на дорогах и осаждающий к востоку.
     *
     * @param list<Cell>        $posts
     * @param list<float>       $healths
     * @param list<list<float>> $besiegers здоровье людей каждого осаждающего: к востоку, к западу, к югу
     *
     * @return array{Game, Band, list<Band>, list<Band>}
     */
    private function holding(int $tick = 1, array $posts = [], array $healths = [100], float $silver = 0.0, array $besiegers = [], int $walls = 0): array
    {
        $world = self::world();
        $world->capital()->discover(0, 0, 1_000_000);
        if ($walls > 0) {
            $world->capital()->raiseWalls($walls);
        }
        $holder = Scenario::numberedBand(0, new Cell(4, 4), ...$healths);
        $holder->changeSilver($silver);
        Arena::order($holder, $tick, Nrav::Firm, new OrderStep(StepTarget::capital(), Action::Hold));
        $bands = [$holder];
        $postBands = [];
        foreach ($posts as $cell) {
            $post = Scenario::numberedBand(\count($bands), $cell, 100);
            Arena::order($post, $tick, Nrav::Firm, new OrderStep(StepTarget::place($cell), Action::TollPost));
            $bands[] = $postBands[] = $post;
        }
        $besiegerBands = [];
        foreach ($besiegers as $i => $people) {
            $besieger = Scenario::numberedBand(\count($bands), [new Cell(5, 4), new Cell(3, 4), new Cell(4, 5)][$i], ...$people);
            $besieger->knowledge()->learnCapital(new Cell(4, 4), 0);
            Arena::order($besieger, $tick, Nrav::Firm, new OrderStep(StepTarget::capital(), Action::Siege));
            $bands[] = $besiegerBands[] = $besieger;
        }

        return [Arena::game($world, $bands, tick: $tick), $holder, $postBands, $besiegerBands];
    }

    private static function world(Route ...$extra): World
    {
        $routes = [
            new Route(new Cell(0, 4), [new Cell(1, 4), new Cell(2, 4), new Cell(3, 4)]),
            new Route(new Cell(8, 4), [new Cell(7, 4), new Cell(6, 4), new Cell(5, 4)]),
            new Route(new Cell(4, 0), [new Cell(4, 1), new Cell(4, 2), new Cell(4, 3)]),
            ...array_values($extra),
        ];

        return Scenario::world(self::MAP, routes: $routes);
    }

    /**
     * @param list<GameEvent> $events
     *
     * @return list<EventType>
     */
    private static function types(array $events): array
    {
        return array_map(static fn (GameEvent $event): EventType => $event->type(), $events);
    }
}
