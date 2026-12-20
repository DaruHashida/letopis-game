<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Geometry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;

final class SideTest extends TestCase
{
    /** @return iterable<string, array{int, int, Side}> */
    public static function directions(): iterable
    {
        yield 'восток' => [5, 0, Side::East];
        yield 'юго-восток' => [5, 5, Side::SouthEast];
        yield 'юг — y растёт вниз' => [0, 5, Side::South];
        yield 'юго-запад' => [-5, 5, Side::SouthWest];
        yield 'запад' => [-5, 0, Side::West];
        yield 'северо-запад' => [-5, -5, Side::NorthWest];
        yield 'север' => [0, -5, Side::North];
        yield 'северо-восток' => [5, -5, Side::NorthEast];
        yield 'почти восток' => [5, 2, Side::East];
        yield 'уже юго-восток' => [5, 3, Side::SouthEast];
        yield 'почти восток с севера' => [5, -2, Side::East];
    }

    #[DataProvider('directions')]
    public function testBetween(int $dx, int $dy, Side $expected): void
    {
        self::assertSame($expected, Side::between(new Cell(10, 10), new Cell(10 + $dx, 10 + $dy)));
    }

    public function testVectorPointsToItsSide(): void
    {
        foreach (Side::cases() as $side) {
            [$dx, $dy] = $side->vector();
            $to = new Cell(10 + (int) round($dx * 10), 10 + (int) round($dy * 10));

            self::assertSame($side, Side::between(new Cell(10, 10), $to));
            self::assertEqualsWithDelta(0 === $side->value % 2 ? 1.0 : 1.4, abs($dx) + abs($dy), 1e-9);
        }
    }
}
