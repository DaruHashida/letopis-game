<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Life;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Respawned;

/**
 * Возрождение разбитой дружины: в 21:00, после жалованья.
 */
final readonly class Respawn
{
    public function __construct(
        private Balance $balance,
        private Newcomers $newcomers,
        private EventLog $events,
    ) {
    }

    public function apply(Band $band, int $tick): void
    {
        if (!$band->awaitsRespawn()) {
            return;
        }
        $people = [];
        for ($i = 0; $i < $this->balance->respawnPeople; ++$i) {
            $people[] = $this->newcomers->next();
        }
        $band->rise($people);
        $this->events->record(new Respawned($tick, $band->id()));
    }
}
