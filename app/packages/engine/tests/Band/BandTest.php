<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Band;

use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Grudge;
use Poka\Engine\Band\Memory;
use Poka\Engine\Band\Transit;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Gait;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\World\Terrain;

final class BandTest extends TestCase
{
    public function testStrengthAndHealth(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100, 80, 30);

        self::assertSame(2.1, $band->strength());
        self::assertSame(70.0, $band->averageHealth());
        self::assertSame(0.0, Scenario::band(new Cell(0, 0))->averageHealth());
    }

    public function testArrivalRemembersWhereFrom(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100);
        $band->setOut(Transit::step(new Cell(1, 0), Terrain::Field, Gait::Normal));
        self::assertEquals(new Cell(0, 0), $band->pos(), 'пока идёт — стоит, где была');
        $band->arrive(new Cell(1, 0));
        self::assertFalse($band->isMoving());

        self::assertEquals([new Cell(1, 0), new Cell(0, 0)], [$band->pos(), $band->prev()]);
    }

    public function testSacksAndFreeSilver(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);
        $band->changeSilver(40);

        self::assertSame(30.0, $band->capacity(new Balance()));
        self::assertSame(25.0, $band->freeSilver(new Balance()));
    }

    public function testDeadLeaveAtZeroHealth(): void
    {
        $band = Scenario::band(new Cell(0, 0), 50, 0, 1, -20);

        self::assertSame(['Б', 'Г'], $band->removeDead());
        self::assertSame([50.0, 1.0], Scenario::healths($band));
    }

    public function testNoDebts(): void
    {
        $band = Scenario::band(new Cell(0, 0), 100);

        $this->expectException(\DomainException::class);
        $band->changeSilver(-1);
    }

    public function testMemory(): void
    {
        $memory = new Memory();
        self::assertSame([null, null, null], [$memory->beatenBy(3), $memory->paidBy(3), $memory->grudge()]);

        $memory->rememberDefeat(3, 100);
        $memory->rememberPayment(4, 120);
        $memory->holdGrudge(new Grudge(3, 100));

        self::assertSame([100, null, 120], [$memory->beatenBy(3), $memory->beatenBy(4), $memory->paidBy(4)]);
        self::assertEquals(new Grudge(3, 100), $memory->grudge());
    }
}
