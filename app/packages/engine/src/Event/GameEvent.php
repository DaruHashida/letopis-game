<?php

declare(strict_types=1);

namespace Poka\Engine\Event;

interface GameEvent
{
    public function tick(): int;

    public function type(): EventType;

    /** @return array<string, scalar|array<array-key, mixed>|null> для журнала */
    public function payload(): array;
}
