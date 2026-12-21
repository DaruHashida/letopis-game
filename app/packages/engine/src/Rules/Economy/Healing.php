<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;

final readonly class Healing
{
    public function __construct(private Balance $balance)
    {
    }

    /** Тик лечения в деревне или в своей столице. */
    public function treat(Band $band): void
    {
        $band->changeSilver(-$band->size() * $this->balance->healCost);
        $this->heal($band, $this->balance->healRate);
    }

    /** Тик в лагере. */
    public function camp(Band $band): void
    {
        $this->heal($band, $this->balance->campHeal);
    }

    /** Тик, когда раны заживают сами. */
    public function mend(Band $band): void
    {
        $this->heal($band, $this->balance->naturalHeal);
    }

    private function heal(Band $band, float $amount): void
    {
        foreach ($band->people() as $person) {
            $person->heal($amount);
        }
    }
}
