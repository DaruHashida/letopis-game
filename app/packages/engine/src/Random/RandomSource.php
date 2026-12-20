<?php

declare(strict_types=1);

namespace Poka\Engine\Random;

/**
 * Весь случай движка. Порядок обращений — часть правил.
 */
interface RandomSource
{
    /** Число из [0, 1). */
    public function float(): float;

    public function uniform(float $lo, float $hi): float;

    /** Целое от $min до $max включительно. */
    public function int(int $min, int $max): int;

    public function chance(float $p): bool;

    /**
     * @template T
     *
     * @param non-empty-list<T> $items
     *
     * @return T
     */
    public function pick(array $items): mixed;

    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return list<T>
     */
    public function shuffle(array $items): array;
}
