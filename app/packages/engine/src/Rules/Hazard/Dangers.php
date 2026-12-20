<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Hazard;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\DangerHit;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Life\WipeReason;
use Poka\Engine\World\World;

/**
 * Гиблое место бьёт при каждом входе, без броска на удачу.
 */
final readonly class Dangers
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private RandomSource $random,
        private Wipe $wipe,
        private EventLog $events,
    ) {
    }

    public function strike(Band $band, int $tick): void
    {
        $cell = $band->pos();
        $kind = $this->world->dangerAt($cell);
        if (null === $kind || $band->isEmpty()) {
            return;
        }
        $effect = $kind->effect();
        $victim = $band->people()[$this->random->int(0, $band->size() - 1)];
        foreach ($band->people() as $person) {
            $person->hurt($person === $victim
                ? $this->random->uniform($effect->hitMin, $effect->hitMax)
                : $this->random->uniform($effect->splashMin, $effect->splashMax));
        }
        $fursLost = (int) ($band->furs() * $effect->furShareLost);
        $band->changeFurs(-$fursLost);
        if ($effect->delayTicks > 0) {
            $band->getStuck($tick + $effect->delayTicks);
        }
        $dead = $band->removeDead();
        $band->knowledge()->markDanger($cell);

        $badlyHurt = !$victim->isDead() && $victim->health() < $this->balance->badlyHurtHealth;
        $this->events->record(new DangerHit(
            $tick,
            $band->id(),
            $cell,
            $kind,
            $victim->name(),
            $badlyHurt ? $victim->name() : null,
            $dead,
            $fursLost,
            $effect->delayTicks,
            true === $band->knowledge()->signs($cell)?->dangerNear,
        ));
        if ($band->isEmpty()) {
            $this->wipe->apply($band, $tick, WipeReason::Beaten);
        }
    }
}
