<?php

declare(strict_types=1);

namespace App\Tests\Order;

use App\Order\TextOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;

/** В мире сценария все деревни зовутся «Село». */
final class TextOrderTest extends TestCase
{
    #[TestDox('Пример из ТЗ: лес у деревни, продать и нанять, сторона света, срок, нрав')]
    public function testFullOrder(): void
    {
        $order = self::parser()->parse('лес у Сел: промышлять; село: продать, нанять 2 до вечера; на северо-восток: разведать до полудня; Лихо', Nrav::Quiet);

        self::assertEquals(new Order(Nrav::Bold, [
            new OrderStep(StepTarget::place(new Cell(1, 2)), Action::Hunt),
            new OrderStep(StepTarget::place(new Cell(2, 2)), Action::SellAndHire, Deadline::Evening, 2),
            new OrderStep(StepTarget::side(Side::NorthEast), Action::Explore, Deadline::Noon),
        ]), $order);
    }

    #[TestDox('Нет нрава — прежний; «твёрдо» узнаётся и через «е»')]
    public function testNrav(): void
    {
        self::assertSame(Nrav::Firm, self::order('село: продать', Nrav::Firm)->nrav);
        self::assertSame(Nrav::Firm, self::order('село: продать; твердо', Nrav::Quiet)->nrav);
        self::assertSame(Nrav::Firm, self::order('село: продать; твёр', Nrav::Quiet)->nrav);
    }

    #[TestDox('Столица и старая дорога')]
    public function testCapitalAndRoad(): void
    {
        $order = self::order('столица: осадить до утра; по старой дороге: идти', Nrav::Quiet);

        self::assertEquals([
            new OrderStep(StepTarget::capital(), Action::Siege, Deadline::Morning),
            new OrderStep(StepTarget::road(), Action::Go),
        ], $order->steps);
    }

    /** @return iterable<string, array{string, non-empty-string}> */
    public static function errors(): iterable
    {
        yield 'незнакомое место' => ['Овражье: продать', 'Шаг 1 «овражье: продать»: не знаем такого места: «овражье».'];
        yield 'непонятное действие' => ['село: плясать', 'Шаг 1 «село: плясать»: не понял, что делать: «плясать».'];
        yield 'недопустимое действие' => ['село: промышлять', 'Шаг 1 «село: промышлять»: «промышлять» там не сделать.'];
        yield 'нет двоеточия' => ['село продать; лихо', 'Шаг 1 «село продать»: нужно «место: что делать».'];
        yield 'плохой нрав' => ['село: продать; смело', 'Не понял нрав «смело»'];
        yield 'четыре шага' => ['село: продать; село: продать; село: продать; село: продать', 'В наказе не больше трёх шагов.'];
        yield 'пусто' => ['', 'В наказе нет шагов.'];
    }

    /** @param non-empty-string $error */
    #[DataProvider('errors')]
    #[TestDox('Ошибка называет непонятную часть: $_dataName')]
    public function testErrors(string $text, string $error): void
    {
        $result = self::parser()->parse($text, Nrav::Quiet);

        self::assertIsString($result);
        self::assertStringStartsWith($error, $result);
    }

    private static function order(string $text, Nrav $previous): Order
    {
        $order = self::parser()->parse($text, $previous);

        return $order instanceof Order ? $order : self::fail($order);
    }

    private static function parser(): TextOrder
    {
        $world = Scenario::world(['FFFRF', 'FFFRF', 'FWVRF', 'FFFCF', 'FFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);
        Arena::knowAll($band, $world);
        $band->knowledge()->learnCapital(new Cell(3, 3), 0);

        return new TextOrder(new BandView($band, $world, new Balance(mapSize: 5), 1), $world);
    }
}
