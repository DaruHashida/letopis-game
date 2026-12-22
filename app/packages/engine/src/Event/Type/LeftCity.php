<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Round;

final readonly class LeftCity implements GameEvent
{
    /**
     * @param string $why осада или блокада
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public string $why,
        public float $health,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::LeftCity;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'why' => $this->why,
            'hp' => Round::whole($this->health),
        ];
    }
}
