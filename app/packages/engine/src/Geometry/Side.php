<?php

declare(strict_types=1);

namespace Poka\Engine\Geometry;

/**
 * Сторона света. Номера — по 45° от востока по часовой стрелке (y вниз).
 */
enum Side: int
{
    case East = 0;
    case SouthEast = 1;
    case South = 2;
    case SouthWest = 3;
    case West = 4;
    case NorthWest = 5;
    case North = 6;
    case NorthEast = 7;

    /** Сторона от клетки $from к клетке $to. */
    public static function between(Cell $from, Cell $to): self
    {
        $angle = atan2($to->y - $from->y, $to->x - $from->x);
        $number = (int) round($angle / (\M_PI / 4));

        return self::from(($number % 8 + 8) % 8);
    }

    /** Как сторону называют в наказе и летописи. */
    public function word(): string
    {
        return match ($this) {
            self::East => 'восток',
            self::SouthEast => 'юго-восток',
            self::South => 'юг',
            self::SouthWest => 'юго-запад',
            self::West => 'запад',
            self::NorthWest => 'северо-запад',
            self::North => 'север',
            self::NorthEast => 'северо-восток',
        };
    }

    /** @return array{float, float} направление для разведки: у диагоналей — по 0,7 */
    public function vector(): array
    {
        return match ($this) {
            self::East => [1.0, 0.0],
            self::SouthEast => [0.7, 0.7],
            self::South => [0.0, 1.0],
            self::SouthWest => [-0.7, 0.7],
            self::West => [-1.0, 0.0],
            self::NorthWest => [-0.7, -0.7],
            self::North => [0.0, -1.0],
            self::NorthEast => [0.7, -0.7],
        };
    }
}
