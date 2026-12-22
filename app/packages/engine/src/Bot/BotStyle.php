<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Order\Order;
use Poka\Engine\Random\RandomSource;

/**
 * Стиль бота: каждый вечер — наказ по своему знанию и тому, что пишет канал.
 */
interface BotStyle
{
    public function name(): string;

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order;
}
