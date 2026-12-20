<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

/**
 * Настоящая карта сезона. Рельеф не меняется; меняются запасы леса, торг сёл и судьба столицы.
 */
final readonly class World
{
    /** @var array<int, Village> ключ клетки → деревня */
    private array $villageByCell;

    /**
     * @param non-empty-list<non-empty-list<Terrain>> $terrain  строки с севера на юг, в строке — с запада на восток
     * @param list<Cell>                              $starts   по id дружины
     * @param list<Village>                           $villages
     * @param array<int, DangerKind>                  $dangers  ключ клетки → вид, по возрастанию ключа
     */
    public function __construct(
        private array $terrain,
        private array $starts,
        private Capital $capital,
        private array $villages,
        private RoadNetwork $roads,
        private array $dangers,
        private ForestStock $forest,
    ) {
        $byCell = [];
        foreach ($villages as $village) {
            $byCell[$village->cell()->key()] = $village;
        }
        $this->villageByCell = $byCell;
    }

    public function size(): int
    {
        return \count($this->terrain);
    }

    public function terrain(Cell $cell): Terrain
    {
        return $this->terrain[$cell->y][$cell->x]
            ?? throw new \OutOfRangeException(\sprintf('Клетки (%d, %d) нет на карте.', $cell->x, $cell->y));
    }

    /** @return list<Cell> */
    public function starts(): array
    {
        return $this->starts;
    }

    public function capital(): Capital
    {
        return $this->capital;
    }

    /** @return list<Village> */
    public function villages(): array
    {
        return $this->villages;
    }

    public function villageAt(Cell $cell): ?Village
    {
        return $this->villageByCell[$cell->key()] ?? null;
    }

    public function roads(): RoadNetwork
    {
        return $this->roads;
    }

    public function dangerAt(Cell $cell): ?DangerKind
    {
        return $this->dangers[$cell->key()] ?? null;
    }

    /** @return array<int, DangerKind> ключ клетки → вид; обход — по x, потом по y */
    public function dangers(): array
    {
        return $this->dangers;
    }

    public function forest(): ForestStock
    {
        return $this->forest;
    }

    public function oldTimersWords(Village $village): OldTimersWords
    {
        return OldTimersWords::about($village->cell(), $this->capital->cell());
    }
}
