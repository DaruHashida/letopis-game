<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\MytDay;

/** 0. К вечернему донесению: сколько мыта собрала застава за сутки. */
final readonly class MytDayPhase implements TickPhase
{
    /** 20:00 — за час до вечера. */
    private const TICKS_BEFORE_EVENING = 7;

    public function __construct(
        private Balance $balance,
        private EventLog $events,
    ) {
    }

    public function run(TickContext $ctx): void
    {
        if ($ctx->tick % $this->balance->ticksPerDay !== $this->balance->ticksPerDay - self::TICKS_BEFORE_EVENING) {
            return;
        }
        foreach ($ctx->game->bands() as $band) {
            if ($band->mytToday() >= 1) {
                $this->events->record(new MytDay($ctx->tick, $band->id(), $band->mytToday(), $band->pos()));
            }
            $band->closeMytDay();
        }
    }
}
