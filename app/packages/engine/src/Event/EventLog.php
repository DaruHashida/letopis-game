<?php

declare(strict_types=1);

namespace Poka\Engine\Event;

final class EventLog
{
    /** @var list<GameEvent> */
    private array $events = [];

    public function record(GameEvent $event): void
    {
        $this->events[] = $event;
    }

    /** @return list<GameEvent> всё, что накопилось с прошлого раза */
    public function drain(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
