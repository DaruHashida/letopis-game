<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;

final readonly class Deserted implements GameEvent
{
    /** @param list<string> $names */
    public function __construct(
        private int $tick,
        public int $bandId,
        public array $names,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Deserted;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'n' => \count($this->names),
            'names' => $this->names,
        ];
    }
}
