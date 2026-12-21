<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\OldTimersWords;

final readonly class HintSpoken implements GameEvent
{
    public function __construct(
        private int $tick,
        public Cell $village,
        public OldTimersWords $words,
        public int $number,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::HintSpoken;
    }

    public function payload(): array
    {
        return ['village' => self::cell($this->village), 'side' => $this->words->side->word(), 'far' => $this->words->distance->value, 'k' => $this->number];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
