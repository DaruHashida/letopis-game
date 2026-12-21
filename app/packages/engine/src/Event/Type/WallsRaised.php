<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;

final readonly class WallsRaised implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $bandId,
        public int $level,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::WallsRaised;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'level' => $this->level,
        ];
    }
}
