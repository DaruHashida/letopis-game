<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

/**
 * Что дружина знает о мире. Путь, разведка и выбор цели — только отсюда, а не с настоящей карты.
 * Ключи массивов — ключи клеток: поиск пути перебирает их каждый тик, и заводить объекты там дорого.
 */
final class Knowledge
{
    /** @var array<int, Terrain> */
    private array $terrain = [];

    /** @var array<int, int> тик, на котором клетку узнали: для летописи */
    private array $learnedAt = [];

    /** @var array<int, CellSigns> приметы есть ровно у тех клеток, где побывали */
    private array $signs = [];

    /** @var array<int, true> */
    private array $dangers = [];

    /** @var array<int, true> */
    private array $depleted = [];

    /** @var array<int, PriceSeen> */
    private array $prices = [];

    /** @var array<int, true> */
    private array $heardWords = [];

    private bool $capitalKnown = false;
    private ?WallsSeen $wallsSeen = null;

    public function terrain(Cell $cell): ?Terrain
    {
        return $this->terrain[$cell->key()] ?? null;
    }

    public function learnedAt(Cell $cell): ?int
    {
        return $this->learnedAt[$cell->key()] ?? null;
    }

    /** @return array<int, int> ключ клетки → тик, когда её узнали; в том порядке, в каком узнавали */
    public function learned(): array
    {
        return $this->learnedAt;
    }

    public function visited(Cell $cell): bool
    {
        return isset($this->signs[$cell->key()]);
    }

    /** @return array<int, Terrain> в том порядке, в каком клетки узнали */
    public function terrains(): array
    {
        return $this->terrain;
    }

    /** @return array<int, CellSigns> в порядке посещения */
    public function visits(): array
    {
        return $this->signs;
    }

    /** @return array<int, true> */
    public function dangers(): array
    {
        return $this->dangers;
    }

    public function signs(Cell $cell): ?CellSigns
    {
        return $this->signs[$cell->key()] ?? null;
    }

    public function isKnownDanger(Cell $cell): bool
    {
        return isset($this->dangers[$cell->key()]);
    }

    public function isDepleted(Cell $cell): bool
    {
        return isset($this->depleted[$cell->key()]);
    }

    public function priceSeen(Cell $village): ?PriceSeen
    {
        return $this->prices[$village->key()] ?? null;
    }

    public function heardWords(Cell $village): bool
    {
        return isset($this->heardWords[$village->key()]);
    }

    public function capitalKnown(): bool
    {
        return $this->capitalKnown;
    }

    /** Сила защитников, какой её видели у стен в последний раз. */
    public function wallsSeen(): ?WallsSeen
    {
        return $this->wallsSeen;
    }

    public function rememberWalls(WallsSeen $seen): void
    {
        $this->wallsSeen = $seen;
    }

    /** Летопись огласила находку: столица на своём месте в карте, а когда её узнали — не важно. */
    public function hearOfCapital(Cell $capital): void
    {
        $this->terrain[$capital->key()] = Terrain::Capital;
        $this->capitalKnown = true;
    }

    public function learnTerrain(Cell $cell, Terrain $terrain, int $tick): void
    {
        $this->terrain[$cell->key()] = $terrain;
        $this->learnedAt[$cell->key()] ??= $tick;
    }

    public function learnCapital(Cell $cell, int $tick): void
    {
        $this->learnTerrain($cell, Terrain::Capital, $tick);
        $this->capitalKnown = true;
    }

    public function visit(Cell $cell, CellSigns $signs): void
    {
        $this->signs[$cell->key()] = $signs;
    }

    public function markDanger(Cell $cell): void
    {
        $this->dangers[$cell->key()] = true;
    }

    public function markDepleted(Cell $forest): void
    {
        $this->depleted[$forest->key()] = true;
    }

    public function rememberPrice(Cell $village, PriceSeen $price): void
    {
        $this->prices[$village->key()] = $price;
    }

    public function hearWords(Cell $village): void
    {
        $this->heardWords[$village->key()] = true;
    }
}
