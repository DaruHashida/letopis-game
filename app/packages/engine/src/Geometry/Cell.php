<?php

declare(strict_types=1);

namespace Poka\Engine\Geometry;

/**
 * Клетка карты. Север сверху: y растёт к югу, x — к востоку.
 */
final readonly class Cell
{
    /** Соседи по кресту: восток, запад, юг, север — порядок важен для случая и поиска пути. */
    private const CROSS = [[1, 0], [-1, 0], [0, 1], [0, -1]];

    private const DIAGONALS = [[1, 1], [1, -1], [-1, 1], [-1, -1]];

    /** Клетка должна укладываться в ключ: по байту на координату. */
    private const MAX_COORDINATE = 255;

    public function __construct(
        public int $x,
        public int $y,
    ) {
    }

    /** @return non-empty-list<array{int, int}> */
    public static function crossSteps(): array
    {
        return self::CROSS;
    }

    /** @return non-empty-list<array{int, int}> */
    public static function allSteps(): array
    {
        return [...self::CROSS, ...self::DIAGONALS];
    }

    public static function fromKey(int $key): self
    {
        return new self($key >> 8, $key & self::MAX_COORDINATE);
    }

    /**
     * Ключ для массивов. Порядок ключей — это порядок клеток «по x, потом по y».
     */
    public function key(): int
    {
        if ($this->x < 0 || $this->y < 0 || $this->x > self::MAX_COORDINATE || $this->y > self::MAX_COORDINATE) {
            throw new \OutOfRangeException(\sprintf('У клетки (%d, %d) вне карты нет ключа.', $this->x, $this->y));
        }

        return $this->x << 8 | $this->y;
    }

    public function equals(self $other): bool
    {
        return $this->x === $other->x && $this->y === $other->y;
    }

    public function shifted(int $dx, int $dy): self
    {
        return new self($this->x + $dx, $this->y + $dy);
    }

    /** Лежит ли клетка на квадратной карте со стороной $size. */
    public function isInside(int $size): bool
    {
        return $this->x >= 0 && $this->y >= 0 && $this->x < $size && $this->y < $size;
    }

    /** Расстояние Чебышёва — «в радиусе». */
    public function cheb(self $other): int
    {
        return max(abs($this->x - $other->x), abs($this->y - $other->y));
    }

    /** Расстояние Манхэттена — «шагов по кресту». */
    public function manh(self $other): int
    {
        return abs($this->x - $other->x) + abs($this->y - $other->y);
    }

    /** @return list<self> соседи по кресту, что лежат на карте */
    public function neighbours4(int $size): array
    {
        return $this->neighbours(self::crossSteps(), $size);
    }

    /** @return list<self> соседи кругом, что лежат на карте */
    public function neighbours8(int $size): array
    {
        return $this->neighbours(self::allSteps(), $size);
    }

    /**
     * То же, что neighbours4(), но ключами.
     *
     * @return list<int>
     */
    public static function neighbourKeys4(int $key, int $size): array
    {
        static $cache = [];

        return $cache[$size][$key] ??= self::keysOf(self::fromKey($key)->neighbours4($size));
    }

    /**
     * То же, что neighbours8(), но ключами.
     *
     * @return list<int>
     */
    public static function neighbourKeys8(int $key, int $size): array
    {
        static $cache = [];

        return $cache[$size][$key] ??= self::keysOf(self::fromKey($key)->neighbours8($size));
    }

    /**
     * @param list<self> $cells
     *
     * @return list<int>
     */
    private static function keysOf(array $cells): array
    {
        return array_map(static fn (self $cell): int => $cell->key(), $cells);
    }

    /**
     * @param list<array{int, int}> $steps
     *
     * @return list<self>
     */
    private function neighbours(array $steps, int $size): array
    {
        $cells = [];
        foreach ($steps as [$dx, $dy]) {
            $cell = $this->shifted($dx, $dy);
            if ($cell->isInside($size)) {
                $cells[] = $cell;
            }
        }

        return $cells;
    }
}
