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

    public function hunt(Band $band, int $tick): void
    {
        $cell = $band->pos();
        $taken = $this->take($band, $this->balance->huntRate * $band->size());
        $this->events->record(new Hunted($tick, $band->id(), $cell, $taken, $this->world->forest()->left($cell) <= 0));
        if ($this->world->forest()->left($cell) > 0 && $band->furs() < $band->capacity($this->balance) && $this->random->float() < $this->balance->beastChance) {
            $this->beast($band, $tick);
        }
    }

    /** Вышел крупный зверь: его берут, но он может ранить. */
    private function beast(Band $band, int $tick): void
    {
        $taken = $this->take($band, $this->balance->beastFurs * $band->size());
        $dead = [];
        $hurt = $this->random->float() < $this->balance->beastInjury;
        if ($hurt) {
            $victim = $band->people()[$this->random->int(0, $band->size() - 1)];
            $victim->hurt($this->random->uniform($this->balance->beastDamageMin, $this->balance->beastDamageMax));
            $dead = $band->removeDead();
        }
        $this->events->record(new BeastAttacked($tick, $band->id(), $band->pos(), $taken, $hurt, $dead));
        if ($band->isEmpty()) {
            $this->wipe->apply($band, $tick, WipeReason::Beaten);
        }
    }

    /** Берут сколько дадут лес и мешки; выбили лес — знают. */
    private function take(Band $band, float $wanted): float
    {
        $cell = $band->pos();
        $forest = $this->world->forest();
        $taken = min($wanted, $forest->left($cell), $band->capacity($this->balance) - $band->furs());
        $band->changeFurs($taken);
        $forest->take($cell, $taken, $band->id());
        if ($forest->left($cell) <= 0) {
            $band->knowledge()->markDepleted($cell);
        }

        return $taken;
    }
}
