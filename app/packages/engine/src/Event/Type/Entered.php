<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Band\CellSigns;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

final readonly class Entered implements GameEvent
{
    /**
     * @param bool                $first      раньше здесь не бывали
     * @param float|null          $price      цена меха, если это деревня
     * @param array<int, Terrain> $discovered что узнали, войдя: ключ клетки → местность
     */
    public function __construct(
        private int $tick,
        public int $bandId,
        public Cell $cell,
        public Cell $from,
        public bool $first,
        public Terrain $terrain,
        public ?float $price,
        public CellSigns $signs,
        public array $discovered,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::Entered;
    }

    public function payload(): array
    {
        return [
            'band' => $this->bandId,
            'cell' => [$this->cell->x, $this->cell->y],
            'frm' => [$this->from->x, $this->from->y],
            'first' => $this->first,
            'terr' => $this->terrain->value,
            // Не round(): до PHP 8.4 он округляет 2,6499… до 2,7, а прототип — до 2,6.
            'price' => null === $this->price ? null : (float) \sprintf('%.1f', $this->price),
            'wolves' => $this->signs->dangerNear,
            'stones' => $this->signs->stones,
            'smoke' => $this->signs->smoke,
            'new_v' => $this->discovered(Terrain::Village),
            'new_r' => $this->discovered(Terrain::Road),
            'new_c' => $this->discovered(Terrain::Capital),
            'new_w' => \count($this->discovered(Terrain::Forest)),
        ];
    }

    /** @return list<array{int, int}> */
    private function discovered(Terrain $terrain): array
    {
        $cells = [];
        foreach (array_keys($this->discovered, $terrain, true) as $key) {
            $cell = Cell::fromKey($key);
            $cells[] = [$cell->x, $cell->y];
        }

        return $cells;
    }
}
