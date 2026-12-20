<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Geometry;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Geometry\Cell;

final class CellTest extends TestCase
{
    public function testDistances(): void
    {
        $cell = new Cell(2, 3);

        self::assertSame(4, $cell->cheb(new Cell(5, 7)));
        self::assertSame(7, $cell->manh(new Cell(5, 7)));
        self::assertSame(4, $cell->cheb(new Cell(-2, 3)));
        self::assertSame(5, $cell->manh(new Cell(0, 0)));
    }

    #[TestDox('Соседи по кресту идут в порядке: восток, запад, юг, север')]
    public function testCrossNeighboursOrder(): void
    {
        self::assertEquals(
            [new Cell(2, 1), new Cell(0, 1), new Cell(1, 2), new Cell(1, 0)],
            (new Cell(1, 1))->neighbours4(3),
        );
    }

    public function testNeighboursStayOnMap(): void
    {
        self::assertCount(8, (new Cell(1, 1))->neighbours8(3));
        self::assertEquals(
            [new Cell(1, 0), new Cell(0, 1), new Cell(1, 1)],
            (new Cell(0, 0))->neighbours8(3),
        );
        self::assertEquals([new Cell(1, 2), new Cell(2, 1)], (new Cell(2, 2))->neighbours4(3));
    }

    #[TestDox('Ключи упорядочены по x, потом по y')]
    public function testKeysAreOrderedByXThenY(): void
    {
        self::assertLessThan((new Cell(1, 0))->key(), (new Cell(0, 25))->key());
        self::assertLessThan((new Cell(3, 5))->key(), (new Cell(3, 4))->key());
        self::assertEquals(new Cell(7, 25), Cell::fromKey((new Cell(7, 25))->key()));
        self::assertEquals(new Cell(255, 255), Cell::fromKey((new Cell(255, 255))->key()));
    }

    #[TestDox('Клетка вне карты не выдаёт себя за чужую')]
    public function testOutsideCellHasNoKey(): void
    {
        $this->expectException(\OutOfRangeException::class);
        (new Cell(3, -1))->key();
    }

    public function testEquality(): void
    {
        self::assertTrue((new Cell(1, 2))->equals(new Cell(1, 2)));
        self::assertFalse((new Cell(1, 2))->equals(new Cell(2, 1)));
        self::assertFalse((new Cell(1, 2))->equals(new Cell(1, 3)));
    }
}
