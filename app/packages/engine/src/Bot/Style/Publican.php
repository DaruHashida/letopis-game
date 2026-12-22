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
 * Мытарь: застава у торга, у чужой столицы — на дороге к ней ради дани и блокады; город берёт с пятью людьми.
 */
final readonly class Publican implements BotStyle
{
    public function __construct(private BotKit $kit)
    {
    }

    public function name(): string
    {
        return 'мытарь';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        return $this->kit->ambushPlan($me, $info, $rng, Action::TollPost, Nrav::Quiet, takeAt: 5, hire: 2);
    }
}
