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
 * Первопроходец: ищет столицу с первого дня и сразу идёт её брать.
 */
final readonly class Trailblazer implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'первопроходец';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        if ($this->kit->holds($me, $info)) {
            return new Order(Nrav::Firm, $this->kit->hold());
        }
        if (null !== $me->capital()) {
            return new Order(Nrav::Firm, $this->kit->take($me, $rng));
        }
        if ($this->kit->broke($me)) {
            return new Order(Nrav::Firm, $this->kit->economy($me, $rng, hire: false));
        }

        return new Order(Nrav::Firm, $this->kit->seek($me, $rng));
    }
}
