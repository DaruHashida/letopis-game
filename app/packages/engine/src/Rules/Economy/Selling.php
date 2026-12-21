<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\PriceSeen;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Sold;
use Poka\Engine\World\Village;

/**
 * Продажа мехов за один тик. Правило 09.
 */
final readonly class Selling
{
    public function __construct(
        private Market $market,
        private EventLog $events,
    ) {
    }

    /** Целые меха — по одному, каждый следующий дешевле; дробный остаток остаётся. */
    public function sell(Band $band, Village $village, int $tick): void
    {
        $furs = (int) $band->furs();
        $gain = 0.0;
        for ($i = 0; $i < $furs; ++$i) {
            $gain += $this->market->price($village);
            $village->recordSale(1);
        }
        $band->changeSilver($gain);
        $band->changeFurs(-$furs);
        $price = $this->market->price($village);
        $this->events->record(new Sold($tick, $band->id(), $village->cell(), $furs, $gain, $price));
        // По этой цене дружина потом судит, куда нести меха.
        $band->knowledge()->rememberPrice($village->cell(), new PriceSeen($tick, $price));
    }
}
