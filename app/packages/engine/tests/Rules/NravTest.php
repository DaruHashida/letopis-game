<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Rules;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Grudge;
use Poka\Engine\Decision\Intent\AttackIntent;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Decision\Intent\DemandIntent;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Intent\TollKind;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Rules\Movement\FleeCell;
use Poka\Engine\Rules\Nrav\NravBehaviours;
use Poka\Engine\Rules\Nrav\Response;
use Poka\Engine\Rules\Nrav\Sighting;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;

/** Правило 13: что нрав делает сам и как отвечает. */
final class NravTest extends TestCase
{
    #[TestDox('Тихо, сила 3,0: от 3,4 уходит, от 3,3 — нет')]
    public function testQuietFleesFromStronger(): void
    {
        self::assertInstanceOf(MoveIntent::class, $this->onSight(Nrav::Quiet, 3.0, 3.4));
        self::assertNull($this->onSight(Nrav::Quiet, 3.0, 3.3));
    }

    #[TestDox('Лихо, сила 4,0: с 2,9 требует мзду, на 3,5 нападает, от 5,3 уходит')]
    public function testBoldTaxesAttacksOrFlees(): void
    {
        self::assertEquals(new DemandIntent(1, TollKind::Mzda), $this->onSight(Nrav::Bold, 4.0, 2.9));
        self::assertEquals(new AttackIntent(1, AttackMode::Plain), $this->onSight(Nrav::Bold, 4.0, 3.5));
        self::assertEquals(new AttackIntent(1, AttackMode::Plain), $this->onSight(Nrav::Bold, 4.0, 5.8));
        self::assertInstanceOf(MoveIntent::class, $this->onSight(Nrav::Bold, 4.0, 6.2));
    }

    #[TestDox('Лихо не трогает того, кто побил его меньше суток назад')]
    public function testBoldSparesFreshWound(): void
    {
        self::assertNull($this->onSight(Nrav::Bold, 4.0, 2.0, beatenAgo: 100));
        self::assertEquals(new DemandIntent(1, TollKind::Mzda), $this->onSight(Nrav::Bold, 4.0, 2.0, beatenAgo: 145));
    }

    #[TestDox('Твёрдо стоит, даже если рядом вдвое сильнее')]
    public function testFirmNeverFlees(): void
    {
        self::assertNull($this->onSight(Nrav::Firm, 2.0, 4.0));
    }

    #[TestDox('Уйти: чужой на востоке — шаг на запад; обидчик запомнен')]
    public function testFleeStepsAway(): void
    {
        $band = null;
        $intent = $this->onSight(Nrav::Quiet, 1.0, 2.0, $band);

        self::assertEquals(new MoveIntent([new Cell(1, 2)], \Poka\Engine\Band\Activity::Fleeing, true), $intent);
        self::assertEquals(new Grudge(1, 500), $band->memory()->grudge());
    }

    #[TestDox('Ответ: тихо уходит от того, кто сильнее в 1,1 раза; твёрдо бьётся; лихо уходит от сильнее в 1,5 раза')]
    public function testResponses(): void
    {
        $nravs = self::nravs();
        $we = Arena::band(0, new Cell(0, 0), 3.0);
        self::assertSame(Response::TryFlee, $nravs->of(Nrav::Quiet)->respond($we, Arena::band(1, new Cell(0, 0), 3.5)));
        self::assertSame(Response::Nothing, $nravs->of(Nrav::Quiet)->respond($we, Arena::band(1, new Cell(0, 0), 3.3)));
        self::assertSame(Response::Fight, $nravs->of(Nrav::Firm)->respond($we, Arena::band(1, new Cell(0, 0), 9.0)));
        self::assertSame(Response::Nothing, $nravs->of(Nrav::Bold)->respond($we, Arena::band(1, new Cell(0, 0), 4.5)));
        self::assertSame(Response::TryFlee, $nravs->of(Nrav::Bold)->respond($we, Arena::band(1, new Cell(0, 0), 4.6)));
    }

    #[TestDox('Засада лихо бьёт тех, кто не больше 1,5 нашей силы; тихо и твёрдо — любого')]
    public function testAmbushTargets(): void
    {
        $nravs = self::nravs();
        $we = Arena::band(0, new Cell(0, 0), 2.0);
        self::assertTrue($nravs->of(Nrav::Bold)->ambushes($we, Arena::band(1, new Cell(0, 0), 2.5)));
        self::assertFalse($nravs->of(Nrav::Bold)->ambushes($we, Arena::band(1, new Cell(0, 0), 3.1)));
        self::assertTrue($nravs->of(Nrav::Firm)->ambushes($we, Arena::band(1, new Cell(0, 0), 5.0)));
        self::assertTrue($nravs->of(Nrav::Quiet)->ambushes($we, Arena::band(1, new Cell(0, 0), 5.0)));
    }

    /** @param-out Band $band */
    private function onSight(Nrav $nrav, float $ours, float $theirs, ?Band &$band = null, ?int $beatenAgo = null): ?Intent
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFFFF', 'FFFFF', 'FFFFF']);
        $band = Arena::band(0, new Cell(2, 2), $ours);
        Arena::knowAll($band, $world);
        $band->follow(new PlanCursor(new Order($nrav, []), 0, $band->pos()));
        $other = Arena::band(1, new Cell(3, 2), $theirs);
        if (null !== $beatenAgo) {
            $band->memory()->rememberDefeat(1, 500 - $beatenAgo);
        }
        $game = Arena::game($world, [$band, $other], tick: 500);

        return self::nravs()->of($nrav)->onSight($band, Arena::context($game, [0 => [1]]));
    }

    private static function nravs(): NravBehaviours
    {
        $balance = new Balance(mapSize: 5);

        return new NravBehaviours($balance, new Sighting($balance, new FleeCell(5)));
    }
}
