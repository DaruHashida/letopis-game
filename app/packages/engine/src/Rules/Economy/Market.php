<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Engine\Balance;
use Poka\Engine\World\Village;

final readonly class Market
{
    public function __construct(private Balance $balance)
    {
    }

    /** Чем больше сегодня продали, тем дешевле мех; ниже доли priceFloor цена не падает. */
    public function price(Village $village): float
    {
        $base = $this->balance->furPrice * ($village->isMarket() ? 1 : $this->balance->villagePriceShare);

        return $base * max($this->balance->priceFloor, 1 - $village->soldToday() / $this->balance->priceSaturation);
    }
}
