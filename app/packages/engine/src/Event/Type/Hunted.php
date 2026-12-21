<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;

final readonly class Hunted implements GameEvent
{
    /**
     * @param bool $empty лес выбит
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public float $furs,
        public bool $big,
        public bool $empty,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Hunted;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'cell' => self::cell($this->cell),
            'n' => $this->furs,
            'big' => $this->big,
            'empty' => $this->empty,
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
