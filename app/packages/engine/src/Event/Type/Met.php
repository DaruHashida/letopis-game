<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;

final readonly class Met implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $bandId,
        public int $otherId,
        public Cell $cell,
        public int $otherPeople,
        public bool $stronger,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Met;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'other' => $this->otherId,
            'cell' => self::cell($this->cell),
            'on' => $this->otherPeople,
            'stronger' => $this->stronger,
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
