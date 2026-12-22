<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\GlorySource;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\World\Village;

/**
 * Мыт с торговых людей у ближней деревни: делят все заставы вокруг неё. Правило 17.
 */
final readonly class MytCollector
{
    public function __construct(private Balance $balance)
    {
    }

    public function collect(Band $band, Game $game): void
    {
        $village = $this->nearestVillage($band, $game);
        if (null === $village) {
            return;
        }
        $rivals = 0;
        foreach ($game->bands() as $other) {
            if (!$other->isEmpty() && Activity::TollPost === $other->activity() && $other->pos()->cheb($village->cell()) <= $this->balance->mytReach) {
                ++$rivals;
            }
        }
        $share = ($village->isMarket() ? 1 : $this->balance->mytVillageShare) / max(1, $rivals);
        $band->changeSilver($this->balance->mytSilver * $share);
        $band->glory()->accrue(GlorySource::Myt, $this->balance->mytGlory * $share * $game->clock()->dayMultiplier());
        $band->collectMyt($this->balance->mytSilver * $share);
    }

    /** При равной дали — первая в списке деревень. */
    private function nearestVillage(Band $band, Game $game): ?Village
    {
        $nearest = null;
        foreach ($game->world()->villages() as $village) {
            $distance = $village->cell()->cheb($band->pos());
            if ($distance <= $this->balance->mytReach && (null === $nearest || $distance < $nearest->cell()->cheb($band->pos()))) {
                $nearest = $village;
            }
        }

        return $nearest;
    }
}
