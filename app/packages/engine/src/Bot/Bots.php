<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Order\Order;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\World\World;

/**
 * Боты сезона: стиль каждой дружины-бота и их генератор случая — их выбор не сдвигает случай мира.
 */
final readonly class Bots
{
    /** @param array<int, BotStyle> $styles id дружины → стиль */
    public function __construct(
        private array $styles,
        private RandomSource $random,
    ) {
    }

    /** Наказ бота; у дружины игрока — null. */
    public function order(Band $band, World $world, Balance $balance, int $day): ?Order
    {
        return ($this->styles[$band->id()] ?? null)?->order(new BandView($band, $world, $balance, $day), PublicInfo::of($world), $this->random);
    }
}
