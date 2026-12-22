<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Round;
use Poka\Engine\Geometry\Cell;

final readonly class Hired implements GameEvent
{
    /** @param string $trait примета нанятого: летопись говорит, кто он */
    public function __construct(
        private int $tick,
        public int $bandId,
        public string $name,
        public Cell $cell,
        public float $cost,
        public string $trait,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Hired;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'name' => $this->name,
            'cell' => self::cell($this->cell),
            'cost' => Round::whole($this->cost),
            'trait' => $this->trait,
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
