<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;

final readonly class BeastAttacked implements GameEvent
{
    /**
     * @param list<string> $dead
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public array $dead,
        public Cell $cell,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::BeastAttacked;
    }

    public function payload(): array
    {
        return ['band' => $this->bandId, 'died' => \count($this->dead), 'names' => $this->dead, 'cell' => self::cell($this->cell)];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
