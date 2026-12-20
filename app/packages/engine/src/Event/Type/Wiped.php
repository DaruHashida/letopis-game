<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Rules\Life\WipeReason;

final readonly class Wiped implements GameEvent
{
    /**
     * @param int|null     $by    id победителя, если разгромили в бою
     * @param list<string> $names кто ушёл, если дружина распалась
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public ?int $by,
        public WipeReason $why,
        public array $names = [],
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Wiped;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'by' => $this->by,
            'why' => $this->why->value,
            'names' => $this->names,
        ];
    }
}
