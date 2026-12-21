<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\BeastAttacked;
use Poka\Engine\Event\Type\Hunted;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Life\WipeReason;
use Poka\Engine\World\World;

/**
 * Промысел за тик в лесу, где стоит дружина. Правило 08.
 */
final readonly class Hunting
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private RandomSource $random,
        private Wipe $wipe,
        private EventLog $events,
    ) {
    }

    /** @param bool $big крупный зверь: вдвое больше мехов, но может ранить */
    public function hunt(Band $band, bool $big, int $tick): void
    {
        $cell = $band->pos();
        $forest = $this->world->forest();
        $rate = $big ? $this->balance->bigGameRate : $this->balance->huntRate;
        $taken = min($rate * $band->size(), $forest->left($cell), $band->capacity($this->balance) - $band->furs());
        $band->changeFurs($taken);
        $forest->take($cell, $taken, $band->id());
        $empty = $forest->left($cell) <= 0;
        $this->events->record(new Hunted($tick, $band->id(), $cell, $taken, $big, $empty));
        if ($empty) {
            $band->knowledge()->markDepleted($cell);
        }
        if ($big && $this->random->float() < $this->balance->bigGameInjury) {
            $this->maul($band, $tick);
        }
    }

    private function maul(Band $band, int $tick): void
    {
        $victim = $band->people()[$this->random->int(0, $band->size() - 1)];
        $victim->hurt($this->random->uniform($this->balance->bigGameDamageMin, $this->balance->bigGameDamageMax));
        $dead = $band->removeDead();
        $this->events->record(new BeastAttacked($tick, $band->id(), $dead, $band->pos()));
        if ($band->isEmpty()) {
            $this->wipe->apply($band, $tick, WipeReason::Beaten);
        }
    }
}
