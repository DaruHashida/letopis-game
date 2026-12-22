<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/**
 * Шаг наказа: куда → что → до какого часа; для найма ещё сколько.
 */
final readonly class OrderStep
{
    public function __construct(
        public StepTarget $target,
        public Action $action,
        public Deadline $deadline = Deadline::UntilDone,
        public int $count = 1,
    ) {
    }
}
