<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\WallsSeen;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\OldTimersWords;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * Дружина глазами своего князя: свои числа и своё знание. Мир — только то, что дружина о нём узнала.
 */
final readonly class BandView
{
    public function __construct(
        private Band $band,
        private World $world,
        private Balance $balance,
        private int $day,
    ) {
    }

    public function balance(): Balance
    {
        return $this->balance;
    }

    public function day(): int
    {
        return $this->day;
    }

    public function id(): int
    {
        return $this->band->id();
    }

    public function size(): int
    {
        return $this->band->size();
    }

    /** Среднее здоровье людей. */
    public function health(): float
    {
        return $this->band->averageHealth();
    }

    public function strength(): float
    {
        return $this->band->strength();
    }

    /** Какую силу защитников видели за стенами столицы и когда. */
    public function wallsSeen(): ?WallsSeen
    {
        return $this->band->knowledge()->wallsSeen();
    }

    public function furs(): float
    {
        return $this->band->furs();
    }

    public function silver(): float
    {
        return $this->band->silver();
    }

    public function capacity(): float
    {
        return $this->band->capacity($this->balance);
    }

    public function pos(): Cell
    {
        return $this->band->pos();
    }

    /** @return array<int, Terrain> ключ клетки → местность, в том порядке, в каком клетки узнали */
    public function terrains(): array
    {
        return $this->band->knowledge()->terrains();
    }

    public function terrain(Cell $cell): ?Terrain
    {
        return $this->band->knowledge()->terrain($cell);
    }

    public function knowsRoad(): bool
    {
        return \in_array(Terrain::Road, $this->terrains(), true);
    }

    public function visited(Cell $cell): bool
    {
        return $this->band->knowledge()->visited($cell);
    }

    public function isKnownDanger(Cell $cell): bool
    {
        return $this->band->knowledge()->isKnownDanger($cell);
    }

    public function isDepleted(Cell $cell): bool
    {
        return $this->band->knowledge()->isDepleted($cell);
    }

    public function heardWords(Cell $village): bool
    {
        return $this->band->knowledge()->heardWords($village);
    }

    /** Торг ли деревня — видно на карте вместе с самой деревней. */
    public function isMarket(Cell $village): bool
    {
        return true === $this->world->villageAt($village)?->isMarket();
    }

    /** Клетка столицы, если дружина о ней знает. */
    public function capital(): ?Cell
    {
        return $this->band->knowledge()->capitalKnown() ? $this->world->capital()->cell() : null;
    }

    /** @return list<array{Cell, OldTimersWords}> слова стариков из деревень, что дружина знает на карте */
    public function words(): array
    {
        $words = [];
        foreach ($this->terrains() as $key => $terrain) {
            $village = Cell::fromKey($key);
            if (Terrain::Village === $terrain && $this->heardWords($village)) {
                $words[] = [$village, OldTimersWords::about($village, $this->world->capital()->cell())];
            }
        }

        return $words;
    }
}
