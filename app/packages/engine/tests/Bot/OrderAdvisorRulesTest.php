<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Bot;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\WallsSeen;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\Gain;
use Poka\Engine\Bot\IdeaKind;
use Poka\Engine\Bot\OrderAdvisor;
use Poka\Engine\Bot\PlanIdea;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Bot\Risk;
use Poka\Engine\Bot\Sighting;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\DangerKind;
use Poka\Engine\World\World;

/**
 * Замыслы по веткам правила 24: когда замысел есть, какая у него выгода и какой риск.
 * Мир: лес в (1,0), село-торг в (2,2), дорога по x = 4, столица в (4,4). Жалованье — 5 на человека, найм — 50, 100, 150.
 */
final class OrderAdvisorRulesTest extends TestCase
{
    private const TICK = 138;
    private const MAP = ['FWFFRFF', 'FFFFRFF', 'FFVFRFF', 'FFFFRFF', 'FFFFCFF', 'FFFFFFF', 'FFFFFFF'];
    /** Ключ клетки села (2,2): x << 8 | y. */
    private const VILLAGE = 2 << 8 | 2;

    /** @return iterable<string, array{int, Gain}> */
    public static function tradeGains(): iterable
    {
        // Мешки — по 10 на человека, мех на торгу — 4: двое унесут на 80, трое на 120, четверо на 160.
        yield 'двое — хватит нанять одного' => [2, Gain::HireOne];
        yield 'трое — хватит на двоих' => [3, Gain::HireTwo];
        yield 'четверо — казна наполнится' => [4, Gain::Treasury];
    }

    #[DataProvider('tradeGains')]
    #[TestDox('Промысел и продажа: выгода по тому, на сколько унесём мехов — $_dataName')]
    public function testTradeGain(int $people, Gain $gain): void
    {
        self::assertSame($gain, self::find(IdeaKind::Hunt, self::band(people: $people))->gain);
        self::assertSame($gain, self::find(IdeaKind::Sell, self::band(people: $people))->gain);
    }

    /** @return iterable<string, array{float, float, float, Risk}> */
    public static function tradeRisks(): iterable
    {
        yield 'всего вдоволь — риск малый' => [100, 1000, 0, Risk::Small];
        yield 'изранены — слабые не дойдут' => [49, 1000, 0, Risk::Wounded];
        yield 'ранены не тяжко' => [50, 1000, 0, Risk::Small];
        yield 'серебра меньше жалованья — платить нечем' => [100, 14, 0, Risk::NoPay];
        yield 'серебра на одно жалованье' => [100, 15, 0, Risk::OneEvening];
        yield 'серебра на два жалованья' => [100, 30, 0, Risk::Small];
    }

    #[DataProvider('tradeRisks')]
    #[TestDox('Промысел: риск — $_dataName')]
    public function testHuntRisk(float $health, float $silver, float $sold, Risk $risk): void
    {
        self::assertSame($risk, self::find(IdeaKind::Hunt, self::band(health: $health, silver: $silver), new PublicInfo(null, false, [self::VILLAGE => $sold]))->risk);
    }

    #[TestDox('Продать меха: торг вчера завалили мехом — цену сбили; продали немного — цена держится')]
    public function testSellCheap(): void
    {
        $cheap = self::find(IdeaKind::Sell, self::band(), new PublicInfo(null, false, [self::VILLAGE => 37]));

        self::assertSame([Risk::Cheap, '2,2', [Action::Sell]], [$cheap->risk, $cheap->place?->x.','.$cheap->place?->y, array_map(static fn (OrderStep $step): Action => $step->action, $cheap->steps)]);
        self::assertSame(Risk::Small, self::find(IdeaKind::Sell, self::band(), new PublicInfo(null, false, [self::VILLAGE => 36]))->risk);
        self::assertSame(Risk::Small, self::find(IdeaKind::Sell, self::band(silver: 0))->risk);
    }

    #[TestDox('Продать меха: известная беда у села — сама примета; в двух шагах — не беда')]
    public function testTradeDanger(): void
    {
        $near = self::find(IdeaKind::Sell, self::band(danger: new Cell(3, 3)));
        $far = self::find(IdeaKind::Sell, self::band(danger: new Cell(4, 4)));

        self::assertSame([Risk::Danger, '3,3'], [$near->risk, $near->place?->x.','.$near->place?->y]);
        self::assertSame(Risk::Small, $far->risk);
    }

    #[TestDox('Продать меха: сильные чужие у села — «рядом ходят люди такого-то»; слабые — не риск')]
    public function testTradeOthers(): void
    {
        $strong = self::find(IdeaKind::Sell, self::band(), seen: [new Sighting(self::TICK, 3, new Cell(2, 4), 5, true)]);
        $weak = self::find(IdeaKind::Sell, self::band(), seen: [new Sighting(self::TICK, 3, new Cell(2, 4), 1, false)]);
        $far = self::find(IdeaKind::Sell, self::band(), seen: [new Sighting(self::TICK, 3, new Cell(2, 5), 5, true)]);

        self::assertSame([Risk::Others, 3], [$strong->risk, $strong->band]);
        self::assertSame(Risk::Small, $weak->risk);
        self::assertSame(Risk::Small, $far->risk);
    }

    #[TestDox('Свои встречи и встречи старше суток в счёт не идут')]
    public function testOwnAndOldSightingsIgnored(): void
    {
        $band = self::band();
        $seen = [new Sighting(self::TICK, $band->id(), new Cell(2, 3), 5, true), new Sighting(self::TICK - 145, 3, new Cell(2, 3), 5, true)];

        self::assertSame(Risk::Small, self::find(IdeaKind::Sell, $band, seen: $seen)->risk);
        self::assertSame(Risk::Others, self::find(IdeaKind::Sell, $band, seen: [new Sighting(self::TICK - 144, 3, new Cell(2, 3), 5, true)])->risk);
    }

    #[TestDox('Искать столицу: со словами стариков — их повторит воевода; только по дороге — без слов; ни того ни другого — замысла нет')]
    public function testSeekCapital(): void
    {
        $words = self::band(capital: false);
        $words->knowledge()->hearWords(new Cell(2, 2));
        $idea = self::find(IdeaKind::SeekCapital, $words);
        self::assertSame([Gain::Capital, Risk::Rivals, '2,2'], [$idea->gain, $idea->risk, $idea->heard?->x.','.$idea->heard?->y]);

        self::assertNull(self::find(IdeaKind::SeekCapital, self::band(capital: false))->heard);
        self::assertNull(self::maybe(IdeaKind::SeekCapital, self::band(capital: false, map: ['FWFFFFF', 'FFFFFFF', 'FFVFFFF', 'FFFFFFF', 'FFFFCFF', 'FFFFFFF', 'FFFFFFF'])));
        self::assertNull(self::maybe(IdeaKind::SeekCapital, self::band()));
    }

    #[TestDox('Расспросить стариков: столица не найдена, деревню не расспрашивали; расспросили или столица известна — замысла нет')]
    public function testAsk(): void
    {
        $idea = self::find(IdeaKind::Ask, self::band(capital: false));
        self::assertSame([Gain::Words, Risk::Small], [$idea->gain, $idea->risk]);
        self::assertEquals([new OrderStep(StepTarget::place(new Cell(2, 2)), Action::Ask)], $idea->steps);

        $asked = self::band(capital: false);
        $asked->knowledge()->hearWords(new Cell(2, 2));
        self::assertNull(self::maybe(IdeaKind::Ask, $asked));
        self::assertNull(self::maybe(IdeaKind::Ask, self::band()));
    }

    #[TestDox('Застава у торга — только если на торгу вчера продавали')]
    public function testMarketPost(): void
    {
        self::assertNull(self::maybe(IdeaKind::MarketPost, self::band()));
        $idea = self::find(IdeaKind::MarketPost, self::band(), new PublicInfo(null, false, [self::VILLAGE => 1]));

        self::assertSame([Gain::Treasury, Risk::Small, Action::TollPost], [$idea->gain, $idea->risk, $idea->steps[0]->action]);
    }

    /** @return iterable<string, array{int, bool, Risk}> */
    public static function preys(): iterable
    {
        yield 'их меньше' => [2, false, Risk::Weaker];
        yield 'вровень' => [3, false, Risk::Even];
        yield 'их больше, но засада' => [5, true, Risk::StrongerAmbush];
    }

    #[DataProvider('preys')]
    #[TestDox('Засада на дороге: сила тех, кого видели, — $_dataName')]
    public function testAmbushRisk(int $people, bool $stronger, Risk $risk): void
    {
        $idea = self::find(IdeaKind::RoadAmbush, self::band(), seen: [new Sighting(self::TICK, 3, new Cell(4, 0), $people, $stronger)]);

        self::assertSame([$risk, 3, Gain::Glory], [$idea->risk, $idea->band, $idea->gain]);
        self::assertEquals(new OrderStep(StepTarget::place(new Cell(4, 0)), Action::Ambush, \Poka\Engine\Order\Deadline::Evening), $idea->steps[0]);
    }

    #[TestDox('Засада садится к свежей встрече, у неё — на ближнюю к встрече клетку дороги, из равных — ближнюю к нам')]
    public function testAmbushSpot(): void
    {
        $seen = [new Sighting(self::TICK - 5, 3, new Cell(4, 0), 2, false), new Sighting(self::TICK, 5, new Cell(5, 3), 2, false)];

        $idea = self::find(IdeaKind::RoadAmbush, self::band(), seen: $seen);

        // От встречи в (5,3) в шаге и (4,2), и (4,3); (4,2) ближе к нам.
        self::assertSame(5, $idea->band);
        self::assertEquals(StepTarget::place(new Cell(4, 2)), $idea->steps[0]->target);
    }

    #[TestDox('Столицу держит другой: пост на дороге и, если нас четверо, осада; держим мы — ни того ни другого')]
    public function testForeignCapital(): void
    {
        $other = new PublicInfo(3, false, []);
        self::assertSame(3, self::find(IdeaKind::CapitalPost, self::band(), $other)->band);
        self::assertNull(self::maybe(IdeaKind::Siege, self::band(people: 3), $other));
        self::assertSame([Risk::Walls, 3], [self::find(IdeaKind::Siege, self::band(people: 4), $other)->risk, self::find(IdeaKind::Siege, self::band(people: 4), $other)->band]);

        $ours = new PublicInfo(self::band()->id(), false, []);
        self::assertNull(self::maybe(IdeaKind::CapitalPost, self::band(), $ours));
        self::assertNull(self::maybe(IdeaKind::Siege, self::band(people: 4), $ours));
    }

    #[TestDox('Взять чужую столицу: стен не видели — риск стены; видели и сил мало — замысла нет; сил хватает — есть')]
    public function testTakeForeign(): void
    {
        $other = new PublicInfo(3, false, []);
        self::assertSame(Risk::Walls, self::find(IdeaKind::Take, self::band(), $other)->risk);

        // Трое здоровых — сила 3; на штурм нужно не меньше 0,9 от сил за стенами.
        self::assertNull(self::maybe(IdeaKind::Take, self::band(walls: 3.4), $other));
        self::assertSame([Risk::Walls, Gain::GloryBig, 3], [self::find(IdeaKind::Take, self::band(walls: 3.3), $other)->risk, self::find(IdeaKind::Take, self::band(walls: 3.3), $other)->gain, self::find(IdeaKind::Take, self::band(walls: 3.3), $other)->band]);
    }

    #[TestDox('Взять пустую столицу: сильные чужие у стен — риск; иначе малый')]
    public function testTakeEmpty(): void
    {
        $nobody = new PublicInfo(null, false, []);

        self::assertSame([Risk::Small, Gain::GloryBig], [self::find(IdeaKind::Take, self::band(), $nobody)->risk, self::find(IdeaKind::Take, self::band(), $nobody)->gain]);
        self::assertSame([Risk::Others, 3], [self::find(IdeaKind::Take, self::band(), $nobody, [new Sighting(self::TICK, 3, new Cell(5, 5), 5, true)])->risk, self::find(IdeaKind::Take, self::band(), $nobody, [new Sighting(self::TICK, 3, new Cell(5, 5), 5, true)])->band]);
    }

    #[TestDox('Держать столицу: риск — блокада, сильные чужие у стен, раны; иначе малый')]
    public function testHold(): void
    {
        $band = self::band(at: new Cell(4, 4));
        $ours = new PublicInfo($band->id(), false, []);

        self::assertSame(Risk::Small, self::find(IdeaKind::Hold, $band, $ours)->risk);
        self::assertSame(Risk::Hunger, self::find(IdeaKind::Hold, $band, new PublicInfo($band->id(), true, []))->risk);
        self::assertSame([Risk::Others, 3], [self::find(IdeaKind::Hold, $band, $ours, [new Sighting(self::TICK, 3, new Cell(4, 5), 5, true)])->risk, self::find(IdeaKind::Hold, $band, $ours, [new Sighting(self::TICK, 3, new Cell(4, 5), 5, true)])->band]);
        self::assertSame(Risk::Wounded, self::find(IdeaKind::Hold, self::band(at: new Cell(4, 4), health: 49), $ours)->risk);
    }

    /** @return iterable<string, array{int, float, int|null}> */
    public static function hires(): iterable
    {
        // Свободно — серебро без жалованья (5 на человека) и запаса (10).
        yield 'на одного не хватает' => [3, 15 + 10 + 49, null];
        yield 'ровно на одного' => [3, 15 + 10 + 50, 1];
        yield 'на двоих' => [3, 15 + 10 + 150, 2];
        yield 'на троих' => [3, 15 + 10 + 300, 3];
        yield 'больше трёх за раз не нанимают' => [3, 10_000, 3];
        yield 'семеро — только одного, восьмой — край' => [7, 10_000, 1];
    }

    #[DataProvider('hires')]
    #[TestDox('Набрать людей: $_dataName')]
    public function testHire(int $people, float $silver, ?int $count): void
    {
        $idea = self::maybe(IdeaKind::Hire, self::band(people: $people, silver: $silver));

        self::assertSame($count, null === $idea ? null : $idea->steps[0]->count);
    }

    #[TestDox('Набрать людей: после найма серебра меньше двух жалований — казны на один вечер')]
    public function testHireLeavesOneEvening(): void
    {
        self::assertSame(Risk::OneEvening, self::find(IdeaKind::Hire, self::band(silver: 15 + 10 + 50))->risk);
        self::assertSame(Risk::Small, self::find(IdeaKind::Hire, self::band(silver: 10_000))->risk);
    }

    #[TestDox('Отлежаться: здоровье ниже 80; сильные чужие рядом — риск')]
    public function testRest(): void
    {
        self::assertNull(self::maybe(IdeaKind::Rest, self::band(health: 80)));
        self::assertSame([Gain::Health, Risk::Small, []], [self::find(IdeaKind::Rest, self::band(health: 79))->gain, self::find(IdeaKind::Rest, self::band(health: 79))->risk, self::find(IdeaKind::Rest, self::band(health: 79))->steps]);
        self::assertSame(Risk::Others, self::find(IdeaKind::Rest, self::band(health: 79), seen: [new Sighting(self::TICK, 3, new Cell(1, 1), 5, true)])->risk);
        // Встречи — подальше от дороги: с засадой замыслов стало бы шесть, и отдых, второй про людей после найма, выпал бы.
        self::assertSame(Risk::Small, self::find(IdeaKind::Rest, self::band(health: 79), seen: [new Sighting(self::TICK, 3, new Cell(0, 4), 5, true)])->risk);
    }

    #[TestDox('Пять и меньше — все, по таблице')]
    public function testFiveOrLessKeptAsIs(): void
    {
        $kinds = array_map(static fn (PlanIdea $idea): IdeaKind => $idea->kind, self::advise(self::band(health: 79, silver: 1000)));

        self::assertSame([IdeaKind::Hunt, IdeaKind::Sell, IdeaKind::Take, IdeaKind::Hire, IdeaKind::Rest], $kinds);
    }

    /** @param list<string> $map */
    private static function band(int $people = 3, float $health = 100, float $silver = 1000, ?Cell $danger = null, bool $capital = true, ?float $walls = null, Cell $at = new Cell(2, 0), array $map = self::MAP): Band
    {
        $world = self::world($map, $danger);
        $band = Scenario::band($at, ...array_fill(0, $people, $health));
        $band->changeSilver($silver - $band->silver());
        Arena::knowAll($band, $world);
        if (null !== $danger) {
            $band->knowledge()->markDanger($danger);
        }
        if ($capital) {
            $band->knowledge()->learnCapital(new Cell(4, 4), 0);
        }
        if (null !== $walls) {
            $band->knowledge()->rememberWalls(new WallsSeen(0, $walls));
        }
        self::$worlds[spl_object_id($band)] = $world;

        return $band;
    }

    /** @var array<int, World> */
    private static array $worlds = [];

    /** @param list<string> $map */
    private static function world(array $map, ?Cell $danger): World
    {
        return Scenario::world($map, null === $danger ? [] : [[$danger, DangerKind::Wolves]]);
    }

    /**
     * @param list<Sighting> $seen
     *
     * @return list<PlanIdea>
     */
    private static function advise(Band $band, PublicInfo $info = new PublicInfo(null, false, []), array $seen = []): array
    {
        $world = self::$worlds[spl_object_id($band)];

        return (new OrderAdvisor())->advise(new BandView($band, $world, new Balance(mapSize: $world->size()), 2), $info, $seen, self::TICK, new ScriptedRandom());
    }

    /** @param list<Sighting> $seen */
    private static function maybe(IdeaKind $kind, Band $band, PublicInfo $info = new PublicInfo(null, false, []), array $seen = []): ?PlanIdea
    {
        foreach (self::advise($band, $info, $seen) as $idea) {
            if ($idea->kind === $kind) {
                return $idea;
            }
        }

        return null;
    }

    /** @param list<Sighting> $seen */
    private static function find(IdeaKind $kind, Band $band, PublicInfo $info = new PublicInfo(null, false, []), array $seen = []): PlanIdea
    {
        return self::maybe($kind, $band, $info, $seen) ?? self::fail("Нет замысла «{$kind->value}».");
    }
}
