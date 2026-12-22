<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Round;
use Poka\Engine\Geometry\Cell;

final readonly class Sold implements GameEvent
{
    /**
     * @param float $price цена после продажи
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public int $furs,
        public float $silver,
        public float $price,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Sold;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'cell' => self::cell($this->cell),
            'furs' => $this->furs,
            'silver' => Round::whole($this->silver),
            'price' => Round::tenths($this->price),
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
