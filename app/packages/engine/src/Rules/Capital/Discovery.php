<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Capital;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\GlorySource;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Clock;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\CapitalFound;
use Poka\Engine\World\Capital;

/**
 * Первая дружина, вошедшая в столицу, находит её и становится держателем. Правило 20.
 */
final readonly class Discovery
{
    public function __construct(
        private Balance $balance,
        private Capital $capital,
        private EventLog $events,
    ) {
    }

    public function enter(Band $band, int $tick): void
    {
        if ($this->capital->isFound() || !$band->pos()->equals($this->capital->cell())) {
            return;
        }
        $this->capital->discover($band->id(), $tick, (new Clock($this->balance, $tick))->announceTick());
        $band->glory()->earn(GlorySource::Discovery, $this->balance->findGlory);
        $this->events->record(new CapitalFound($tick, $band->id(), $band->pos()));
    }
}
