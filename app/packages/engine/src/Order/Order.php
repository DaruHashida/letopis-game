<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/**
 * Наказ: нрав и до трёх шагов.
 */
final readonly class Order
{
    /** @param list<OrderStep> $steps */
    public function __construct(
        public Nrav $nrav,
        public array $steps,
    ) {
    }
}
