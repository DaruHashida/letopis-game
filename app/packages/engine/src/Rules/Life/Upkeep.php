<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Life;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Person;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Deserted;

/**
 * Жалованье и разбег, каждый вечер в 21:00.
 */
final readonly class Upkeep
{
    public function __construct(
        private Balance $balance,
        private Wipe $wipe,
        private EventLog $events,
    ) {
    }

    public function collect(Band $band, int $tick): void
    {
        if ($band->isEmpty() || $band->useGrace()) {
            return;
        }
        $cost = $band->size() * $this->balance->upkeep;
        if ($band->silver() >= $cost) {
            $band->payUpkeep($cost);

            return;
        }

        $short = $cost - $band->silver();
        $band->failUpkeep();
        $leaving = min($band->size(), (int) ceil($short / $this->balance->upkeep));
        if ($band->unpaidDays() < $this->balance->unpaidDaysToFallApart) {
            $leaving = min($leaving, $band->size() - 1);
        }
        if ($leaving === $band->size()) {
            $this->wipe->apply($band, $tick, WipeReason::FellApart);
        } elseif ($leaving > 0) {
            $this->desert($band, $leaving, $tick);
        }
    }

    private function desert(Band $band, int $leaving, int $tick): void
    {
        $people = $band->people();
        usort($people, static fn (Person $a, Person $b): int => [$a->health(), $a->name()] <=> [$b->health(), $b->name()]);
        // Оставшиеся так и стоят от слабого к сильному: от их порядка зависит, на кого падёт случай.
        $band->replacePeople(\array_slice($people, $leaving));
        $names = array_map(static fn (Person $person): string => $person->name(), \array_slice($people, 0, $leaving));
        $this->events->record(new Deserted($tick, $band->id(), $names));
    }
}
