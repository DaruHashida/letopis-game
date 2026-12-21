<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\AttackIntent;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Decision\Intent\DemandIntent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Intent\TollKind;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Type\BattleFought;
use Poka\Engine\Event\Type\TollPaid;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\Rules\Conflict\Battle;
use Poka\Engine\Rules\Conflict\Encounters;
use Poka\Engine\Rules\Conflict\Loot;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Movement\FleeCell;
use Poka\Engine\Rules\Nrav\NravBehaviours;
use Poka\Engine\Rules\Nrav\Sighting;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\World;

/** Правила 14–18: встречи, бой, засада, пошлина, мзда. */
final class ConflictTest extends TestCase
{
    private EventLog $events;
    private World $world;

    protected function setUp(): void
    {
        $this->events = new EventLog();
        $this->world = Scenario::world(['FFWFF', 'FFWFF', 'FFCFF', 'FFFFF', 'FFFFF']);
    }

    #[TestDox('Шанс победы: 3,0 на 2,0 — 0,835; на держателя за стенами — 0,604; из засады 2,0 на 3,0 — 0,361; поровну — 0,5')]
    public function testBattleChance(): void
    {
        self::assertEqualsWithDelta(0.835, $this->chance(3.0, 2.0, AttackMode::Plain), 0.0005);
        self::assertEqualsWithDelta(0.361, $this->chance(2.0, 3.0, AttackMode::Ambush), 0.0005);
        self::assertSame(0.5, $this->chance(2.0, 2.0, AttackMode::Plain));

        $this->world->capital()->raiseWalls(1);
        $this->world->capital()->seize(1);
        self::assertEqualsWithDelta(0.604, $this->chance(3.0, 2.0, AttackMode::Plain, new Cell(2, 2)), 0.0005);
    }

    #[TestDox('Победа на 9-й день: +180 за бой и 15% славы проигравшего')]
    public function testVictoryGlory(): void
    {
        [$a, $d] = $this->pair(3.0, 2.0);
        $d->glory()->earn(\Poka\Engine\Band\GlorySource::Siege, 400);
        $this->fight($a, $d, AttackMode::Plain, tick: 1100);

        self::assertSame([240, 340], [$a->glory()->total(), $d->glory()->total()]);
        self::assertSame(['победы' => 180, 'отнятая' => 60], $a->glory()->bySource());
    }

    #[TestDox('Засада победила: забирает 75% мехов и половину серебра; что не влезло в мешки — пропадает')]
    public function testAmbushLoot(): void
    {
        [$a, $d] = $this->pair(3.0, 2.0);
        $a->changeFurs(25);
        $d->changeFurs(20);
        $d->changeSilver(40);
        $this->fight($a, $d, AttackMode::Ambush);

        self::assertSame([5.0, 20.0], [$d->furs(), $d->silver()]);
        self::assertSame([30.0, 20.0], [$a->furs(), $a->silver()]);
    }

    #[TestDox('Проигравший пришёл из леса — отступает туда 15 тиков, даже при «тихо», и помнит победителя')]
    public function testLoserRetreats(): void
    {
        [$a, $d] = $this->pair(3.0, 2.0);
        $d->stepTo(new Cell(2, 1));
        $d->stepTo(new Cell(1, 1));
        $this->fight($a, $d, AttackMode::Plain);

        $retreat = $d->transit();
        self::assertNotNull($retreat);
        self::assertEquals(new Cell(2, 1), $retreat->to);
        self::assertSame(15, $retreat->ticksLeft);
        self::assertSame(0, $d->memory()->grudge()?->bandId);
    }

    #[TestDox('Засады бьют первыми; кто уже бился в этом тике, во второй встрече не участвует')]
    public function testAmbushersStrikeFirst(): void
    {
        $bands = [
            Arena::band(0, new Cell(1, 1), 3.0),
            Arena::band(1, new Cell(1, 1), 1.0),
            Arena::band(2, new Cell(0, 1), 3.0),
        ];
        $ctx = $this->context($bands, hidden: [2], arrived: [1]);
        $ctx->decide(0, new AttackIntent(1, AttackMode::Plain));
        $ctx->decide(2, new AttackIntent(1, AttackMode::Plain));
        $this->encounters(new ScriptedRandom(0.0, ...array_fill(0, 7, 0.0)))->resolve($ctx);

        $battles = $this->battles();
        self::assertCount(1, $battles);
        self::assertSame([2, AttackMode::Ambush], [$battles[0]->attackerId, $battles[0]->mode]);
    }

    #[TestDox('Застава 3,0 требует с 2,0, «твёрдо» отказывает — бой')]
    public function testFirmRefusesDuty(): void
    {
        $bands = [Arena::band(0, new Cell(1, 1), 3.0), Arena::band(1, new Cell(1, 2), 2.0)];
        self::nrav($bands[1], Nrav::Firm);
        $ctx = $this->context($bands, arrived: [1]);
        $ctx->decide(0, new DemandIntent(1, TollKind::Duty));
        $this->encounters(new ScriptedRandom(...array_fill(0, 6, 0.0)))->resolve($ctx);

        self::assertSame([EventType::TollRefused, EventType::BattleFought], $this->types());
    }

    #[TestDox('Застава 3,0, проходит «тихо» 2,0: пытается уйти с шансом 0,85; не ушла — платит 20% мехов и 10% серебра, не меньше 5')]
    public function testQuietTriesToFleeThenPays(): void
    {
        // Трое против троих: шанс уйти 0,7 и 0,15 за скрытный ход.
        $bands = [Arena::band(0, new Cell(1, 1), 3.0), Scenario::numberedBand(1, new Cell(1, 2), 70, 70, 60)];
        self::nrav($bands[1], Nrav::Quiet);
        $bands[1]->changeFurs(10);
        $bands[1]->changeSilver(20);
        $ctx = $this->context($bands, arrived: [1]);
        $ctx->decide(0, new DemandIntent(1, TollKind::Duty));
        $this->encounters(new ScriptedRandom(0.85))->resolve($ctx);

        self::assertEquals([new TollPaid(1, 1, 0, TollKind::Duty, 2.0, 5.0)], $this->events->drain());
        self::assertSame([8.0, 15.0], [$bands[1]->furs(), $bands[1]->silver()]);
        self::assertTrue($ctx->isEngaged(0) && $ctx->isEngaged(1));
    }

    #[TestDox('Ушла: стычки нет, обе делают своё')]
    public function testEscape(): void
    {
        // Трое против троих: шанс уйти 0,7 и 0,15 за скрытный ход.
        $bands = [Arena::band(0, new Cell(1, 1), 3.0), Scenario::numberedBand(1, new Cell(1, 2), 70, 70, 60)];
        self::nrav($bands[1], Nrav::Quiet);
        $ctx = $this->context($bands, arrived: [1]);
        $ctx->decide(0, new DemandIntent(1, TollKind::Duty));
        $this->encounters(new ScriptedRandom(0.84))->resolve($ctx);

        self::assertSame([EventType::Escaped], $this->types());
        self::assertFalse($ctx->isEngaged(1));
    }

    #[TestDox('Цель сама уходит в этом тике — на неё напали, бросок на уход до перехода; от засады не уйти')]
    public function testOwnFlightIsTheAnswer(): void
    {
        $bands = [Arena::band(0, new Cell(1, 1), 3.0), Arena::band(1, new Cell(1, 1), 3.0)];
        self::nrav($bands[1], Nrav::Firm);
        $ctx = $this->context($bands);
        $ctx->decide(0, new AttackIntent(1, AttackMode::Plain));
        $ctx->decide(1, new MoveIntent([new Cell(1, 0)], \Poka\Engine\Band\Activity::Fleeing, true));
        $this->encounters(new ScriptedRandom(0.69))->resolve($ctx);

        self::assertSame([EventType::Escaped], $this->types());
    }

    #[TestDox('Мзда: 40% мехов и 20% серебра, но не меньше 5')]
    public function testMzda(): void
    {
        $bands = [Arena::band(0, new Cell(1, 1), 4.0), Arena::band(1, new Cell(1, 1), 2.8)];
        self::nrav($bands[1], Nrav::Bold);
        $bands[1]->changeFurs(10);
        $bands[1]->changeSilver(60);
        $ctx = $this->context($bands);
        $ctx->decide(0, new DemandIntent(1, TollKind::Mzda));
        $this->encounters(new ScriptedRandom())->resolve($ctx);

        self::assertEquals([new TollPaid(1, 1, 0, TollKind::Mzda, 4.0, 12.0)], $this->events->drain());
    }

    #[TestDox('Пошлина: 30 мехов и 60 серебра — 6 и 6; 0 мехов и 3 серебра — всё серебро')]
    public function testDutyAmounts(): void
    {
        $loot = new Loot(new Balance());
        $balance = new Balance();
        [$a, $d] = $this->pair(3.0, 2.0);
        $d->changeFurs(30);
        $d->changeSilver(60);
        self::assertSame([6.0, 6.0], $loot->take($d, $a, $balance->dutyFurs, $balance->dutySilver, $balance->tollMin));

        [$a, $d] = $this->pair(3.0, 2.0);
        $d->changeSilver(3);
        self::assertSame([0.0, 3.0], $loot->take($d, $a, $balance->dutyFurs, $balance->dutySilver, $balance->tollMin));
    }

    private function chance(float $sa, float $sd, AttackMode $mode, ?Cell $at = null): float
    {
        [$a, $d] = $this->pair($sa, $sd, $at);
        $this->fight($a, $d, $mode);

        return $this->battles()[0]->chance;
    }

    /** @return array{Band, Band} */
    private function pair(float $sa, float $sd, ?Cell $at = null): array
    {
        $at ??= new Cell(1, 1);

        return [Arena::band(0, $at, $sa), Arena::band(1, $at, $sd)];
    }

    private function fight(Band $a, Band $d, AttackMode $mode, int $tick = 1): void
    {
        $random = new ScriptedRandom(0.0, ...array_fill(0, $a->size() + $d->size(), 0.0));
        $game = Arena::game($this->world, [$a, $d], $random, $tick);
        $this->battle($random)->fight($a, $d, $mode, new TickContext($game));
    }

    /**
     * @param list<Band> $bands
     * @param list<int>  $hidden
     * @param list<int>  $arrived
     */
    private function context(array $bands, array $hidden = [], array $arrived = []): TickContext
    {
        $ctx = Arena::context(Arena::game($this->world, $bands), arrived: $arrived);
        foreach ($hidden as $id) {
            $ctx->rememberHidden($id);
        }

        return $ctx;
    }

    private function encounters(RandomSource $random): Encounters
    {
        $balance = new Balance(mapSize: 5);

        return new Encounters($balance, $this->world, $random, new NravBehaviours($balance, new Sighting($balance, new FleeCell(5))), new Loot($balance), $this->battle($random), $this->events);
    }

    private function battle(RandomSource $random): Battle
    {
        $balance = new Balance(mapSize: 5);

        return new Battle($balance, $this->world, $random, new Siege($balance, $this->world), new Loot($balance), new Wipe($balance, $this->world->capital(), $this->events), $this->events);
    }

    private static function nrav(Band $band, Nrav $nrav): void
    {
        $band->follow(new PlanCursor(new Order($nrav, []), 0, $band->pos()));
    }

    /** @return list<BattleFought> */
    private function battles(): array
    {
        return array_values(array_filter($this->events->drain(), static fn (GameEvent $event): bool => $event instanceof BattleFought));
    }

    /** @return list<EventType> */
    private function types(): array
    {
        return array_map(static fn (GameEvent $event): EventType => $event->type(), $this->events->drain());
    }
}
