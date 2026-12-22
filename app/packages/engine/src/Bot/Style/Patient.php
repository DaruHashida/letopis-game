<?php

declare(strict_types=1);

namespace Poka\Engine\Bot\Style;

use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotKit;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Random\RandomSource;

/**
 * Терпеливый: копит серебро, нанимает с шестого дня, с седьмого по трое, город берёт с девятого дня.
 */
final readonly class Patient implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'терпеливый';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        if ($this->kit->holds($me, $info)) {
            return new Order(Nrav::Firm, $this->kit->hold());
        }
        if (null !== $me->capital() && $me->day() >= 9) {
            return new Order(Nrav::Firm, $this->kit->take($me, $rng));
        }

        return new Order(Nrav::Quiet, $this->kit->economy($me, $rng, hire: $me->day() >= 6, count: $me->day() >= 7 ? 3 : 2));
    }
}
