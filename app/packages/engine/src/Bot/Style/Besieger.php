<?php

declare(strict_types=1);

namespace Poka\Engine\Bot\Style;

use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotKit;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Random\RandomSource;

/**
 * Осадник: нанимает по трое и с четырьмя людьми встаёт под стены — чужой город осаждает, свободный берёт.
 */
final readonly class Besieger implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'осадник';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        if ($this->kit->holds($me, $info)) {
            return new Order(Nrav::Firm, $this->kit->hold());
        }
        if (!$this->kit->broke($me) && null !== $me->capital() && $me->size() >= 4) {
            // Осада держится, пока стоят: весь день под стенами.
            return new Order(Nrav::Firm, $this->kit->otherHolds($me, $info)
                ? [new OrderStep(StepTarget::capital(), Action::Siege, Deadline::Evening)]
                : $this->kit->take($me, $rng));
        }

        return new Order(Nrav::Firm, $this->kit->economy($me, $rng, count: 3));
    }
}
