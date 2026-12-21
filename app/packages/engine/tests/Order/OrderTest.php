<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Order;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Gait;
use Poka\Engine\Order\InvalidOrder;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Order\StepStatus;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Tests\Support\Scenario;

/** Правило 04: наказ, сроки, проверка. */
final class OrderTest extends TestCase
{
    #[TestDox('Срок «до полудня» при t₀ = 0 истекает на тике 90; «пока не сделаем» — никогда')]
    public function testDeadlines(): void
    {
        self::assertFalse(Deadline::Noon->hasPassed(89));
        self::assertTrue(Deadline::Noon->hasPassed(90));
        self::assertSame([66, 138], [Deadline::Morning->ticks(), Deadline::Evening->ticks()]);
        self::assertFalse(Deadline::UntilDone->hasPassed(10_000));
    }

    #[TestDox('Исход шага сообщают только при смене; новый наказ — с чистого листа')]
    public function testStepReportedOnChange(): void
    {
        $plan = new PlanCursor(new Order(Nrav::Firm, []), 0, new Cell(0, 0));
        self::assertTrue($plan->report(0, StepStatus::Stuck));
        self::assertFalse($plan->report(0, StepStatus::Stuck));
        self::assertTrue($plan->report(0, StepStatus::Done));
        self::assertTrue($plan->report(1, StepStatus::Done));
    }

    #[TestDox('Нрав задаёт ход: только «тихо» ходит скрытно')]
    public function testNravSetsGait(): void
    {
        self::assertSame([Gait::Stealth, Gait::Normal, Gait::Normal], array_map(static fn (Nrav $nrav): Gait => $nrav->gait(), Nrav::cases()));
    }

    #[TestDox('Годный наказ: деревня, лес, поле, дорога к столице и сторона света')]
    public function testValidOrder(): void
    {
        [$validator, $band] = $this->setUpOrder();
        $validator->check(new Order(Nrav::Quiet, [
            new OrderStep(StepTarget::place(new Cell(2, 0)), Action::SellAndHire, count: 3),
            new OrderStep(StepTarget::place(new Cell(0, 0)), Action::BigGame),
            new OrderStep(StepTarget::side(Side::North), Action::Explore),
        ]), $band);
        $validator->check(new Order(Nrav::Bold, [
            new OrderStep(StepTarget::here(), Action::Ambush),
            new OrderStep(StepTarget::road(), Action::Go),
        ]), $band);
        $this->addToAssertionCount(1);
    }

    #[TestDox('Отвергается: четвёртый шаг, наём больше трёх, промысел в деревне, неизвестная столица и клетка')]
    public function testInvalidOrders(): void
    {
        [$validator, $band] = $this->setUpOrder();
        $wait = new OrderStep(StepTarget::here(), Action::Wait);
        $cases = [
            'четыре шага' => [$wait, $wait, $wait, $wait],
            'нанять четверых' => [new OrderStep(StepTarget::place(new Cell(2, 0)), Action::Hire, count: 4)],
            'нанять ноль' => [new OrderStep(StepTarget::place(new Cell(2, 0)), Action::Hire, count: 0)],
            'промысел в деревне' => [new OrderStep(StepTarget::place(new Cell(2, 0)), Action::Hunt)],
            'столица неизвестна' => [new OrderStep(StepTarget::capital(), Action::Take)],
            'клетка неизвестна' => [new OrderStep(StepTarget::place(new Cell(4, 4)), Action::Wait)],
            'разведка не в сторону' => [new OrderStep(StepTarget::here(), Action::Explore)],
        ];
        foreach ($cases as $what => $steps) {
            try {
                $validator->check(new Order(Nrav::Firm, $steps), $band);
                self::fail("Принят наказ: $what");
            } catch (InvalidOrder) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return array{OrderValidator, \Poka\Engine\Band\Band} */
    private function setUpOrder(): array
    {
        $world = Scenario::world(['WFVFF', 'RFFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(1, 0), 100);
        foreach ([[0, 0], [1, 0], [2, 0], [0, 1]] as [$x, $y]) {
            $band->knowledge()->learnTerrain(new Cell($x, $y), $world->terrain(new Cell($x, $y)), 0);
        }

        return [new OrderValidator($world), $band];
    }
}
