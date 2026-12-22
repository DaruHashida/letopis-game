<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;

final readonly class CapitalTaken implements GameEvent
{
    /**
     * @param int|null $fromId у кого взяли; null — столица стояла пустой
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public ?int $fromId,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::CapitalTaken;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'from' => $this->fromId,
        ];
    }
}
