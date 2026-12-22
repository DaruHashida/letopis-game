<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Life;

use Poka\Engine\Band\Band;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Starved;

/**
 * Голод в городе и холод под стенами: каждый тик минус здоровье, дошёл до нуля — умер.
 */
final readonly class Starvation
{
    public function __construct(
        private Wipe $wipe,
        private EventLog $events,
    ) {
    }

    /** @param string $why голод или холод */
    public function suffer(Band $band, float $loss, string $why, int $tick): void
    {
        foreach ($band->people() as $person) {
            $person->hurt($loss);
        }
        $dead = $band->removeDead();
        if ([] === $dead) {
            return;
        }
        $this->events->record(new Starved($tick, $band->id(), $dead, $why));
        if ($band->isEmpty()) {
            $this->wipe->apply($band, $tick, WipeReason::DiedOut);
        }
    }
}
