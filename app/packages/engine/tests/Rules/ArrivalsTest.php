<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Transit;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Gait;
use Poka\Engine\Rules\Capital\Discovery;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\Rules\Hazard\Dangers;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\Rules\Knowledge\Visibility;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Movement\Arrivals;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\DangerKind;
use Poka\Engine\World\World;

/** Правило 02, «Время в пути», и вход в клетку. */
final class ArrivalsTest extends TestCase
{
    private EventLog $events;

    protected function setUp(): void
    {
        $this->events = new EventLog();
    }

    #[TestDox('Переход по дороге, назначенный в тике 10, кончается входом в тике 16; до того ничего не происходит')]
    public function testTransitTakesExactlyItsTicks(): void
    {
        $world = Scenario::world(['FRFF', 'FFFF', 'FFFF', 'FFFF'], [[new Cell(1, 0), DangerKind::Wolves]]);
        $band = Scenario::band(new Cell(0, 0), 100);
        self::setOut($band, new Cell(1, 0), $world);
        $arrivals = $this->arrivals($world, new ScriptedRandom(0, 0.0));

        for ($tick = 11; $tick < 16; ++$tick) {
            self::assertSame([], $arrivals->advance([$band], $tick), "тик $tick");
        }
        self::assertTrue($band->isMoving());
        self::assertEquals(new Cell(0, 0), $band->pos());
        self::assertNull($band->knowledge()->terrain(new Cell(1, 0)));
        self::assertSame([], $this->events->drain());

        self::assertSame([0], $arrivals->advance([$band], 16));
        self::assertFalse($band->isMoving());
        self::assertEquals([new Cell(1, 0), new Cell(0, 0)], [$band->pos(), $band->prev()]);
        self::assertSame([70.0], Scenario::healths($band));
        self::assertSame([EventType::Entered, EventType::DangerHit], $this->types());
        self::assertSame([], $arrivals->advance([$band], 17));
    }

    public function testStandingBandDoesNotDelayOthers(): void
    {
        $world = Scenario::world(['FR', 'FF']);
        $standing = Scenario::band(new Cell(0, 1), 100);
        $walker = Scenario::numberedBand(1, new Cell(0, 0), 100);
        self::setOut($walker, new Cell(1, 0), $world);
        $arrivals = $this->arrivals($world, new ScriptedRandom());

        for ($tick = 1; $tick < 6; ++$tick) {
            $arrivals->advance([$standing, $walker], $tick);
        }

        self::assertSame([1], $arrivals->advance([$standing, $walker], 6));
    }

    public function testEnteredTellsWhatIsNew(): void
    {
        $world = Scenario::world(['FFFV', 'FFWR', 'FFFF', 'FFFF'], [[new Cell(1, 0), DangerKind::Wolves]]);
        $band = Scenario::band(new Cell(1, 1), 100);
        $arrivals = $this->arrivals($world, new ScriptedRandom());
        $band->knowledge()->learnTerrain(new Cell(2, 1), $world->terrain(new Cell(2, 1)), 0);

        $this->walk($band, new Cell(2, 1), $world, $arrivals);
        $this->walk($band, new Cell(3, 1), $world, $arrivals);
        $this->walk($band, new Cell(3, 0), $world, $arrivals);
        $this->walk($band, new Cell(3, 1), $world, $arrivals);
        $entered = array_map(static fn (GameEvent $event): array => $event->payload(), $this->events->drain());

        self::assertSame(
            ['band' => 0, 'cell' => [2, 1], 'frm' => [1, 1], 'first' => true, 'terr' => 'W', 'price' => null, 'wolves' => true,
                'stones' => true, 'smoke' => false, 'new_v' => [[3, 0]], 'new_r' => [[3, 1]], 'new_c' => [], 'new_w' => 0],
            $entered[0],
        );
        self::assertSame([[], [], true], [$entered[1]['new_v'], $entered[1]['new_r'], $entered[1]['first']]);
        self::assertSame(4.0, $entered[2]['price']);
        self::assertFalse($entered[3]['first']);
    }

    #[TestDox('Засека держит 18 тиков: дружина стоит и видна')]
    public function testAbatisHoldsButDoesNotHide(): void
    {
        $world = Scenario::world(['FW', 'FF'], [[new Cell(1, 0), DangerKind::Abatis]]);
        $band = Scenario::band(new Cell(0, 0), 100);
        $watcher = Scenario::numberedBand(1, new Cell(0, 0), 100);

        $tick = $this->walk($band, new Cell(1, 0), $world, $this->arrivals($world, new ScriptedRandom(0, 0.0)));

        self::assertSame($tick + 18, $band->stuckUntil());
        self::assertFalse($band->isMoving());
        $seen = (new Visibility(new Balance(), $world->capital(), new ScriptedRandom()))->look([$band, $watcher], [0]);
        self::assertSame([1 => [0], 0 => [1]], [1 => $seen[1], 0 => $seen[0]]);
    }

    #[TestDox('Погибла при входе — вошла, но дальше её нет; остальные идут своим чередом')]
    public function testWipedOnArrival(): void
    {
        $world = Scenario::world(['FFF', 'FFF', 'FFF'], [[new Cell(1, 0), DangerKind::Wolves]]);
        $weak = Scenario::band(new Cell(0, 0), 10);
        $other = Scenario::numberedBand(1, new Cell(2, 0), 100);
        self::setOut($weak, new Cell(1, 0), $world);
        self::setOut($other, new Cell(1, 0), $world);
        $arrivals = $this->arrivals($world, new ScriptedRandom(0, 0.0, 0, 0.0));

        for ($tick = 1; $tick < 9; ++$tick) {
            $arrivals->advance([$weak, $other], $tick);
        }

        self::assertSame([0, 1], $arrivals->advance([$weak, $other], 9));
        self::assertTrue($weak->isEmpty());
        self::assertSame([70.0], Scenario::healths($other));
        self::assertSame([EventType::Entered, EventType::DangerHit, EventType::Wiped, EventType::Entered, EventType::DangerHit], $this->types());
    }

    private function arrivals(World $world, ScriptedRandom $random): Arrivals
    {
        $balance = new Balance();
        $wipe = new Wipe($balance, $world->capital(), $this->events);

        return new Arrivals(
            $world,
            new Reveal($balance, $world, new Market($balance)),
            new Dangers($balance, $world, $random, $wipe, $this->events),
            new Discovery($balance, $world->capital(), $this->events),
            $this->events,
        );
    }

    /** @return int тик прихода */
    private function walk(Band $band, Cell $to, World $world, Arrivals $arrivals): int
    {
        self::setOut($band, $to, $world);
        for ($tick = 1; $band->isMoving(); ++$tick) {
            $arrivals->advance([$band], $tick);
        }

        return $tick - 1;
    }

    private static function setOut(Band $band, Cell $to, World $world): void
    {
        $band->setOut(Transit::step($to, $world->terrain($to), Gait::Normal));
    }

    /** @return list<EventType> */
    private function types(): array
    {
        return array_map(static fn (GameEvent $event): EventType => $event->type(), $this->events->drain());
    }
}
