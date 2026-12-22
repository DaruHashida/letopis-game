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
 * Хозяйственник: копит людей промыслом и торгом, город берёт с шестью людьми или с десятого дня.
 */
final readonly class Householder implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'хозяйственник';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        if ($this->kit->holds($me, $info)) {
            return new Order(Nrav::Firm, $this->kit->hold());
        }
        if (null !== $me->capital() && ($me->size() >= 6 || $me->day() >= 10)) {
            return new Order(Nrav::Firm, $this->kit->take($me, $rng));
        }

        return new Order(Nrav::Quiet, $this->kit->economy($me, $rng));
    }
}
