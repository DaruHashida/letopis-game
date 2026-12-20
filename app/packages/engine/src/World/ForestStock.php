<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

/**
 * Сколько мехов осталось в каждой клетке леса.
 */
final readonly class ForestStock
{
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

    /** Вне леса — ноль. */
    public function left(Cell $cell): float
    {
        return $this->left[$cell->key()] ?? 0.0;
    }
}
