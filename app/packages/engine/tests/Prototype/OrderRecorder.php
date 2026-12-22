<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Order\Order;
use Poka\Engine\Random\RandomSource;

/**
 * Стиль бота, что записывает отданные наказы — их сверяют с наказами ботов прототипа.
 */
final readonly class OrderRecorder implements BotStyle
{
    /** @param \ArrayObject<int, array{int, Order}> $orders id дружины и наказ, по порядку */
    public function __construct(
        private BotStyle $style,
        private \ArrayObject $orders,
    ) {
    }

    public function name(): string
    {
        return $this->style->name();
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        $order = $this->style->order($me, $info, $rng);
        $this->orders->append([$me->id(), $order]);

        return $order;
    }
}
