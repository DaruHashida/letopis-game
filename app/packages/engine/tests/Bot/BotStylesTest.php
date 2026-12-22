<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Bot;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Bot\Style\RandomStyle;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Order\TargetKind;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\World;

/**
 * Проверки из правила 23.
 */
final class BotStylesTest extends TestCase
{
    #[TestDox('Хозяйственник с пустыми мешками: промысел, торг с наймом двоих и снова промысел до утра')]
    public function testHouseholderHuntsThenSells(): void
    {
        $world = Scenario::world(['FWFFF', 'FFFFF', 'FFVFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);
        $band->changeSilver(45);
        foreach ([new Cell(0, 0), new Cell(1, 0), new Cell(2, 2)] as $cell) {
            $band->knowledge()->learnTerrain($cell, $world->terrain($cell), 0);
        }

        $order = BotStyles::byName('хозяйственник')->order(self::view($band, $world, day: 1), self::nobody(), new ScriptedRandom());

        self::assertEquals(new Order(Nrav::Quiet, [
            new OrderStep(StepTarget::place(new Cell(1, 0)), Action::Hunt),
            new OrderStep(StepTarget::place(new Cell(2, 2)), Action::SellAndHire, count: 2),
            new OrderStep(StepTarget::place(new Cell(1, 0)), Action::Hunt, Deadline::Morning),
        ]), $order);
    }

    #[TestDox('Мытарь у чужой столицы весь день стоит заставой на дороге в 3 шагах от неё')]
    public function testPublicanPostsOnRoadToForeignCapital(): void
    {
        $world = Scenario::world(['FFFRFFF', 'FFFRFFF', 'FFFRFFF', 'FFFCFFF', 'FFFFFFF', 'FFFFFFF', 'FFFFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);
        $band->changeSilver(100);
        $band->knowledge()->learnTerrain(new Cell(0, 0), $world->terrain(new Cell(0, 0)), 0);
        $band->knowledge()->learnTerrain(new Cell(3, 0), $world->terrain(new Cell(3, 0)), 0);
        $band->knowledge()->learnCapital(new Cell(3, 3), 0);

        $order = BotStyles::byName('мытарь')->order(self::view($band, $world, day: 4, size: 7), new PublicInfo(5, false, []), new ScriptedRandom());

        self::assertEquals(new Order(Nrav::Quiet, [new OrderStep(StepTarget::place(new Cell(3, 0)), Action::TollPost, Deadline::Evening)]), $order);
    }

    #[TestDox('Держит столицу — ровно «столица → держать → до утра», у всех стилей, кроме случайного')]
    public function testHolderHolds(): void
    {
        $world = Scenario::world(['FFF', 'FCF', 'FFF']);
        $band = Scenario::band(new Cell(1, 1), 100, 100, 100, 100, 100, 100);
        $band->changeSilver(500);
        Arena::knowAll($band, $world);
        $band->knowledge()->learnCapital(new Cell(1, 1), 0);

        foreach (BotStyles::all() as $style) {
            if ($style instanceof RandomStyle) {
                continue;
            }
            $order = $style->order(self::view($band, $world, day: 12, size: 3), new PublicInfo(0, false, []), new ScriptedRandom());
            self::assertEquals([new OrderStep(StepTarget::capital(), Action::Hold, Deadline::Morning)], $order->steps, $style->name());
        }
    }

    #[TestDox('Боты не читают настоящую карту: не зная столицы, ни один стиль к ней не идёт')]
    public function testNoCapitalStepsWithoutKnowingIt(): void
    {
        $world = Scenario::world(['FWFRF', 'FFFRF', 'FFVRF', 'FFFRF', 'WFFRF']);
        $band = Scenario::band(new Cell(0, 0), ...array_fill(0, 8, 100.0));
        $band->changeSilver(500);
        Arena::knowAll($band, $world);
        $random = SeededRandom::fromSeed(1);

        foreach ([null, 3] as $holder) {
            foreach (BotStyles::all() as $style) {
                for ($i = 0; $i < 20; ++$i) {
                    $order = $style->order(self::view($band, $world, day: 12), new PublicInfo($holder, true, []), $random);
                    foreach ($order->steps as $step) {
                        self::assertNotSame(TargetKind::Capital, $step->target->kind, $style->name());
                    }
                }
            }
        }
    }

    #[TestDox('Случайный бот отдаёт только годные наказы')]
    public function testRandomOrdersAreValid(): void
    {
        $world = Scenario::world(['FWFRF', 'FMFRF', 'FFVRF', 'SFFRF', 'WFFCF']);
        $band = Scenario::band(new Cell(3, 4), 100, 100, 100);
        Arena::knowAll($band, $world);
        $band->knowledge()->learnCapital(new Cell(3, 4), 0);
        $random = SeededRandom::fromSeed(7);
        $validator = new OrderValidator();
        $style = new RandomStyle();

        for ($i = 0; $i < 200; ++$i) {
            $validator->check($style->order(self::view($band, $world, day: 3), self::nobody(), $random), $band);
        }
        $this->addToAssertionCount(1);
    }

    private static function view(Band $band, World $world, int $day, int $size = 5): BandView
    {
        return new BandView($band, $world, new Balance(mapSize: $size), $day);
    }

    private static function nobody(): PublicInfo
    {
        return new PublicInfo(null, false, []);
    }
}
