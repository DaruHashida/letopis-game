<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Order\StepStatus;

final readonly class StepChanged implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $bandId,
        public int $step,
        public StepStatus $status,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::StepChanged;
    }

    public function payload(): array
    {
        $payload = ['band' => $this->bandId, 'i' => $this->step, 'done' => StepStatus::Done === $this->status];
        if (StepStatus::Stuck === $this->status) {
            $payload['stuck'] = true;
        }

        return $payload;
    }
}
