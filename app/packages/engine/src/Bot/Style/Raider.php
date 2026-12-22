<?php

declare(strict_types=1);

namespace Poka\Engine\Bot\Style;

use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotKit;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Random\RandomSource;

/**
 * Разбойник: засада у торга или на дороге к чужой столице, город берёт с шестью людьми.
 */
final readonly class Raider implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'разбойник';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        return $this->kit->ambushPlan($me, $info, $rng, Action::Ambush, Nrav::Bold, takeAt: 6, hire: 1);
    }
}
