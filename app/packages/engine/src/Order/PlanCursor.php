<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

use Poka\Engine\Geometry\Cell;

/**
 * Где дружина в своём наказе: номер шага, когда наказ вступил в силу, где было «здесь», сколько нанято в шаге.
 */
final class PlanCursor
{
    private int $index = 0;
    private int $hired = 0;

    /** @var array<int, StepStatus> что последний раз сообщали о каждом шаге */
    private array $reported = [];

    public function __construct(
        public readonly Order $order,
        public readonly int $startTick,
        public readonly Cell $here,
    ) {
    }

    public function index(): int
    {
        return $this->index;
    }

    public function step(): ?OrderStep
    {
        return $this->order->steps[$this->index] ?? null;
    }

    public function isPastEnd(): bool
    {
        return $this->index >= \count($this->order->steps);
    }

    public function restart(): void
    {
        $this->index = 0;
    }

    public function next(): void
    {
        ++$this->index;
        $this->hired = 0;
    }

    public function finish(): void
    {
        $this->index = \count($this->order->steps);
    }

    public function hired(): int
    {
        return $this->hired;
    }

    public function countHire(): void
    {
        ++$this->hired;
    }

    /** Запоминает, в каком состоянии шаг; true — если оно сменилось и о нём стоит сказать. */
    public function report(int $step, StepStatus $status): bool
    {
        if (($this->reported[$step] ?? null) === $status) {
            return false;
        }
        $this->reported[$step] = $status;

        return true;
    }
}
