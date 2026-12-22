<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;

final readonly class BeastAttacked implements GameEvent
{
    /**
     * @param float        $furs взяли мехов
     * @param bool         $hurt зверь ранил одного
     * @param list<string> $dead
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public float $furs,
        public bool $hurt,
        public array $dead,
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
        return ['band' => $this->bandId, 'cell' => self::cell($this->cell), 'n' => $this->furs, 'hurt' => $this->hurt, 'died' => \count($this->dead), 'names' => $this->dead];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
