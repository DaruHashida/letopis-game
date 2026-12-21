<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Rules\Economy\Healing;
use Poka\Engine\Tests\Support\Scenario;

/** Правило 11. */
final class HealingTest extends TestCase
{
    #[TestDox('4 человека по 30: за три тика в деревне 90 у каждого и −12 серебра')]
    public function testTreatment(): void
    {
        $band = Scenario::band(new Cell(0, 0), 30, 30, 30, 30);
        $band->changeSilver(20);
        for ($i = 0; $i < 3; ++$i) {
            (new Healing(new Balance()))->treat($band);
        }

        self::assertSame([90.0, 90.0, 90.0, 90.0], Scenario::healths($band));
        self::assertSame(8.0, $band->silver());
        self::assertTrue((new Healing(new Balance()))->isHealed($band));
    }

    public function testHealthStopsAtHundred(): void
    {
        $band = Scenario::band(new Cell(0, 0), 95, 20);
        $band->changeSilver(100);
        for ($i = 0; $i < 4; ++$i) {
            (new Healing(new Balance()))->treat($band);
        }

        self::assertSame([100.0, 100.0], Scenario::healths($band));
    }

    public function testOneWoundedIsEnoughToStay(): void
    {
        self::assertFalse((new Healing(new Balance()))->isHealed(Scenario::band(new Cell(0, 0), 100, 89.9)));
    }

    public function testCampAndNaturalHealing(): void
    {
        $healing = new Healing(new Balance());
        $camp = Scenario::band(new Cell(0, 0), 60);
        $way = Scenario::band(new Cell(0, 0), 60, 60, 60);
        for ($i = 0; $i < 15; ++$i) {
            $healing->mend($way);
        }
        for ($i = 0; $i < 10; ++$i) {
            $healing->camp($camp);
        }

        self::assertSame([64.5, 64.5, 64.5], Scenario::healths($way));
        self::assertSame([75.0], Scenario::healths($camp));
    }
}
