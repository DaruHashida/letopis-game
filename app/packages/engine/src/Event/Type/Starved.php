<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;

final readonly class Starved implements GameEvent
{
    /**
     * @param list<string> $dead
     * @param string       $why  голод или холод
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public array $dead,
        public string $why,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Starved;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'names' => $this->dead,
            'why' => $this->why,
        ];
    }
}
