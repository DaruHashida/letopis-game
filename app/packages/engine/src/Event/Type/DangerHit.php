<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\DangerKind;

final readonly class DangerHit implements GameEvent
{
    /**
     * @param string|null  $hurt     имя жертвы, если она выжила, но тяжело ранена
     * @param list<string> $dead
     * @param bool         $moreNear рядом есть ещё одно гиблое место
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public DangerKind $kind,
        public string $victim,
        public ?string $hurt,
        public array $dead,
        public int $fursLost,
        public int $delay,
        public bool $moreNear,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::DangerHit;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'cell' => [$this->cell->x, $this->cell->y],
            'died' => \count($this->dead),
            'names' => $this->dead,
            'kind' => $this->kind->value,
            'victim' => $this->victim,
            'hurt' => $this->hurt,
            'furs_lost' => $this->fursLost,
            'delay' => $this->delay,
            'more' => $this->moreNear,
        ];
    }
}
