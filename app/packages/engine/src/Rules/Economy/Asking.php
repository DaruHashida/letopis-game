<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Asked;
use Poka\Engine\World\World;

/**
 * Расспросить стариков в деревне о столице. Правило 07.
 */
final readonly class Asking
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private EventLog $events,
    ) {
    }

    public function canAsk(Band $band): bool
    {
        return null !== $this->world->villageAt($band->pos())
            && !$band->knowledge()->heardWords($band->pos())
            && $band->silver() >= $this->balance->askCost;
    }

    public function ask(Band $band, int $tick): void
    {
        $village = $this->world->villageAt($band->pos()) ?? throw new \LogicException('Расспрашивают только в деревне.');
        $band->changeSilver(-$this->balance->askCost);
        $band->knowledge()->hearWords($village->cell());
        $this->events->record(new Asked($tick, $band->id(), $village->cell(), $this->world->oldTimersWords($village)));
    }
}
