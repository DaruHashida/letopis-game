<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\OldTimersWords;

final readonly class Asked implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public OldTimersWords $words,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Asked;
    }

    public function payload(): array
    {
        return ['band' => $this->bandId, 'cell' => self::cell($this->cell), 'side' => $this->words->side->word(), 'far' => $this->words->distance->value];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
