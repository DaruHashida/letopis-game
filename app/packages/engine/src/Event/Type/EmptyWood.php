<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;

final readonly class EmptyWood implements GameEvent
{
    /**
     * @param bool $others до нас здесь промышляли чужие
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public bool $others,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::EmptyWood;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'cell' => self::cell($this->cell),
            'others' => $this->others,
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
