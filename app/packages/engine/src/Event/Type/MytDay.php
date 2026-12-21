<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Round;
use Poka\Engine\Geometry\Cell;

/** Сколько мыта застава собрала за сутки. */
final readonly class MytDay implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $bandId,
        public float $silver,
        public Cell $cell,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::MytDay;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'silver' => Round::whole($this->silver),
            'cell' => self::cell($this->cell),
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
