<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

/**
 * Сколько мехов осталось в каждой клетке леса. Зверь за сезон не возвращается.
 */
final class ForestStock
{
    /** @var array<int, int> ключ клетки → id дружины, что промышляла там последней */
    private array $lastHunter = [];

    /** @param array<int, float> $left ключ клетки → мехов */
    private function __construct(private array $left)
    {
    }

    /** @param iterable<Cell> $forest */
    public static function full(iterable $forest, float $perCell): self
    {
        $left = [];
        foreach ($forest as $cell) {
            $left[$cell->key()] = $perCell;
        }

        return new self($left);
    }

    public function left(Cell $cell): float
    {
        return $this->left[$cell->key()] ?? 0.0;
    }

    public function take(Cell $cell, float $furs, int $bandId): void
    {
        $this->left[$cell->key()] = $this->left($cell) - $furs;
        $this->lastHunter[$cell->key()] = $bandId;
    }

    public function lastHunter(Cell $cell): ?int
    {
        return $this->lastHunter[$cell->key()] ?? null;
    }
}
