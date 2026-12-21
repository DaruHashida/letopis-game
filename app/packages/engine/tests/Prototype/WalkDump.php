<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Person;
use Poka\Engine\Band\Transit;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Rules\Capital\Discovery;
use Poka\Engine\Rules\Economy\Healing;
use Poka\Engine\Rules\Hazard\Dangers;
use Poka\Engine\Rules\Knowledge\Visibility;
use Poka\Engine\Rules\Life\Respawn;
use Poka\Engine\Rules\Life\Upkeep;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Movement\Arrivals;
use Poka\Engine\Rules\Movement\Explorer;
use Poka\Engine\Rules\Movement\Pathfinder;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\Terrain;

/**
 * Десять суток ходьбы по тому же распорядку, что в dump_walk.py.
 */
final class WalkDump
{
    private const TICKS = 1440;

    private int $tick = 0;

    /** @var list<string> */
    private array $out = [];

    private readonly SeasonStart $season;
    private readonly EventLog $events;
    private readonly Arrivals $arrivals;
    private readonly Visibility $visibility;
    private readonly Upkeep $upkeep;
    private readonly Respawn $respawn;
    private readonly Healing $healing;
    private readonly Pathfinder $pathfinder;
    private readonly Explorer $explorer;

    private function __construct(int $seed)
    {
        $this->season = $season = new SeasonStart($seed);
        $this->events = new EventLog();
        $wipe = new Wipe($season->balance, $season->world->capital(), $this->events);
        $dangers = new Dangers($season->balance, $season->world, $season->random, $wipe, $this->events);
        $discovery = new Discovery($season->balance, $season->world->capital(), $this->events);
        $this->arrivals = new Arrivals($season->world, $season->reveal, $dangers, $discovery, $this->events);
        $this->visibility = new Visibility($season->balance, $season->world->capital(), $season->random);
        $this->upkeep = new Upkeep($season->balance, $wipe, $this->events);
        $this->respawn = new Respawn($season->balance, $season->newcomers, $this->events);
        $this->healing = new Healing($season->balance);
        $this->pathfinder = new Pathfinder($season->balance);
        $this->explorer = new Explorer($season->balance, $this->pathfinder);
        foreach ($season->bands as $band) {
            Scenario::nrav($band, 1 === $band->id() % 2 ? Nrav::Quiet : Nrav::Firm);
        }
    }

    public static function ofSeed(int $seed): string
    {
        $walk = new self($seed);
        while ($walk->tick < self::TICKS) {
            $walk->step();
            if (0 === $walk->tick % 120) {
                foreach ($walk->season->bands as $band) {
                    array_push($walk->out, ...$walk->state($band));
                }
            }
        }

        return implode("\n", [
            ...$walk->out,
            ...array_map(self::event(...), array_filter($walk->events->drain(), static fn (GameEvent $event): bool => EventType::CapitalFound !== $event->type())),
            'random '.$walk->season->random->int(0, 0xFFFFFFFE),
        ])."\n";
    }

    private function step(): void
    {
        $bands = $this->season->bands;
        if (0 === $this->tick % 144 && $this->tick > 0) {
            foreach ($bands as $band) {
                $this->upkeep->collect($band, $this->tick);
            }
            foreach ($bands as $band) {
                $this->respawn->apply($band, $this->tick);
            }
        }
        if (50 === $this->tick % 100) {
            foreach ($bands as $band) {
                if (!$band->isEmpty()) {
                    $band->changeFurs(7.3);
                    $band->changeSilver(5 * $band->id());
                }
            }
        }
        $arrived = $this->arrivals->advance($bands, $this->tick);
        $seen = [];
        foreach ($this->visibility->look($bands, $arrived) as $id => $others) {
            if ([] !== $others) {
                $seen[] = $id.':'.implode(',', $others);
            }
        }
        if ([] !== $seen) {
            $this->out[] = $this->tick.' видят '.implode(' ', $seen);
        }
        foreach ($bands as $band) {
            $this->act($band);
        }
        ++$this->tick;
    }

    private function act(Band $band): void
    {
        $balance = $this->season->balance;
        if ($band->isEmpty() || $band->isMoving()) {
            $this->healing->mend($band);

            return;
        }
        if ($this->tick < ($band->stuckUntil() ?? 0)) {
            $this->healing->camp($band);

            return;
        }
        $inVillage = null !== $this->season->world->villageAt($band->pos());
        if ($inVillage && $band->averageHealth() < 95 && $band->freeSilver($balance) >= $band->size()) {
            $this->healing->treat($band);

            return;
        }
        $path = $this->choose($band);
        if (null !== $path) {
            $band->setOut(Transit::step($path[0], $this->season->world->terrain($path[0]), $band->gait()));
        }
        $this->healing->mend($band);
    }

    /** @return non-empty-list<Cell>|null */
    private function choose(Band $band): ?array
    {
        $knowledge = $band->knowledge();
        $what = (intdiv($this->tick, 150) + $band->id()) % 3;
        if (0 === $what) {
            $terrains = $knowledge->terrains();

            return $this->pathfinder->find($knowledge, $band->pos(), static fn (int $key): bool => Terrain::Village === ($terrains[$key] ?? null))['path'] ?? null;
        }
        if (1 === $what && $knowledge->capitalKnown()) {
            $capital = $this->season->world->capital()->cell()->key();

            return $this->pathfinder->find($knowledge, $band->pos(), static fn (int $key): bool => $key === $capital, true, 0.5)['path'] ?? null;
        }

        return $this->explorer->path($band, Side::from((intdiv($this->tick, 60) + $band->id()) % 8));
    }

    /** @return list<string> */
    private function state(Band $band): array
    {
        return [
            \sprintf(
                '%d дружина %d %d,%d ход %d меха %.6f серебро %.6f разгромов %d выбыла %d',
                $this->tick,
                $band->id(),
                $band->pos()->x,
                $band->pos()->y,
                $band->transit()->ticksLeft ?? 0,
                $band->furs(),
                $band->silver(),
                $band->wipes(),
                $band->isOut(),
            ),
            'люди '.implode(' ', array_map(
                static fn (Person $person): string => \sprintf('%s(%s):%.6f', $person->name(), $person->trait(), $person->health()),
                $band->people(),
            )),
            ...SeasonStart::knowledge($band),
        ];
    }

    private static function event(GameEvent $event): string
    {
        $payload = $event->payload();
        if (\in_array($event->type()->value, ['wiped', 'out'], true)) {
            // Этого ключа в прототипе нет: он нужен летописи.
            unset($payload['names']);
        }

        return \sprintf(
            '%d %s %s',
            $event->tick(),
            $event->type()->value,
            json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION),
        );
    }
}
