<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Life;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Person;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Out;
use Poka\Engine\Event\Type\Wiped;
use Poka\Engine\World\Capital;

/**
 * Разгром: дружина осталась без людей.
 */
final readonly class Wipe
{
    public function __construct(
        private Balance $balance,
        private Capital $capital,
        private EventLog $events,
    ) {
    }

    /** @param int|null $by id победителя */
    public function apply(Band $band, int $tick, WipeReason $why, ?int $by = null): void
    {
        $names = array_map(static fn (Person $person): string => $person->name(), $band->people());
        if ($this->capital->holderId() === $band->id()) {
            $this->capital->release();
        }
        $forever = $band->wipes() + 1 >= $this->balance->wipesToOut;
        $band->perish($forever, Activity::wiped($why));
        $this->events->record($forever ? new Out($tick, $band->id(), $by, $why, $names) : new Wiped($tick, $band->id(), $by, $why, $names));
    }
}
