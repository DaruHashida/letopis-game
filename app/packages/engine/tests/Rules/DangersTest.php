<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Type\DangerHit;
use Poka\Engine\Event\Type\Wiped;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Rules\Hazard\Dangers;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Life\WipeReason;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\DangerKind;

/** Правило 12. Случай: номер жертвы, затем по числу на человека — доля между наименьшим и наибольшим уроном. */
final class DangersTest extends TestCase
{
    #[TestDox('Медведь задрал одного: удар 105, остальным по 3')]
    public function testBearKills(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);

        $events = self::strike($band, DangerKind::Bear, new ScriptedRandom(1, 0.5, 0.9, 0.5));

        self::assertSame([97.0, 97.0], Scenario::healths($band));
        self::assertEquals([new DangerHit(10, 0, new Cell(0, 0), DangerKind::Bear, 'Б', null, ['Б'], 0, 0, false)], $events);
        self::assertTrue($band->knowledge()->isKnownDanger(new Cell(0, 0)));
        self::assertNull($band->stuckUntil());
    }

    #[TestDox('Трясина: из 23,6 меха пропадают 11, шесть тиков выбираются; раненый назван')]
    public function testQuagmire(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100, 100);
        $band->changeFurs(23.6);

        $events = self::strike($band, DangerKind::Quagmire, new ScriptedRandom(0, 0.4, 0.0));

        self::assertEqualsWithDelta(12.6, $band->furs(), 1e-9);
        self::assertSame(16, $band->stuckUntil());
        self::assertSame([30.0, 95.0], Scenario::healths($band));
        self::assertEquals([new DangerHit(10, 0, new Cell(0, 0), DangerKind::Quagmire, 'А', 'А', [], 11, 6, false)], $events);
    }

    public function testLightWoundIsNotMentioned(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100);
        $events = self::strike($band, DangerKind::Wolves, new ScriptedRandom(0, 1.0));

        self::assertSame([40.0], Scenario::healths($band));
        self::assertInstanceOf(DangerHit::class, $events[0]);
        self::assertNull($events[0]->hurt);
    }

    #[TestDox('Второй вход в известное место — снова удар')]
    public function testStrikesAgain(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100);
        self::strike($band, DangerKind::Wolves, new ScriptedRandom(0, 0.0));
        self::strike($band, DangerKind::Wolves, new ScriptedRandom(0, 0.0));

        self::assertSame([40.0], Scenario::healths($band));
    }

    #[TestDox('Последний человек погиб — разгром без победителя')]
    public function testLastPersonDies(): void
    {
        $band = Scenario::band(new Cell(0, 0), 30);

        $events = self::strike($band, DangerKind::Wolves, new ScriptedRandom(0, 1 / 30));

        self::assertTrue($band->awaitsRespawn());
        self::assertCount(2, $events);
        self::assertEquals(new Wiped(10, 0, null, WipeReason::Beaten), $events[1]);
    }

    public function testSafeCell(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100);

        self::assertSame([], self::strike($band, null, new ScriptedRandom()));
        self::assertFalse($band->knowledge()->isKnownDanger(new Cell(0, 0)));
    }

    /** @return list<GameEvent> */
    private static function strike(Band $band, ?DangerKind $kind, ScriptedRandom $random): array
    {
        $world = Scenario::world(['F'], null === $kind ? [] : [[$band->pos(), $kind]]);
        $events = new EventLog();
        $wipe = new Wipe(new Balance(), $world->capital(), $events);
        (new Dangers(new Balance(), $world, $random, $wipe, $events))->strike($band, 10);
        self::assertTrue($random->isSpent());

        return $events->drain();
    }
}
