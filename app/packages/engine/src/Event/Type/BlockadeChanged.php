<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;

final readonly class BlockadeChanged implements GameEvent
{
    /**
     * @param list<int> $posts
     */
    public function __construct(
        private int $tick,
        public bool $on,
        public ?int $holderId,
        public array $posts,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::BlockadeChanged;
    }

    public function payload(): array
    {
        return [
            'on' => $this->on,
            'owner' => $this->holderId,
            'posts' => $this->posts,
        ];
    }
}
