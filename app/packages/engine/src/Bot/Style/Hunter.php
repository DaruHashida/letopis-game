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
 * Ловчий: промышляет «лихо» — со слабых мзда, на равных бой; город берёт с пятью людьми.
 */
final readonly class Hunter implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'ловчий';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        if ($this->kit->holds($me, $info)) {
            return new Order(Nrav::Bold, $this->kit->hold());
        }
        if (null !== $me->capital() && $me->size() >= 5) {
            return new Order(Nrav::Bold, $this->kit->take($me, $rng));
        }

        return new Order(Nrav::Bold, $this->kit->economy($me, $rng));
    }
}
