<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;

/** Поджог: верхний венец сгорел. */
final readonly class WallsBurned implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $level,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::WallsBurned;
    }

    public function payload(): array
    {
        return [
            'level' => $this->level,
        ];
    }
}
