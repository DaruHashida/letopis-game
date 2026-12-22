<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Bot;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Bot\IdeaKind;
use Poka\Engine\Bot\OrderAdvisor;
use Poka\Engine\Bot\PlanIdea;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Bot\Risk;
use Poka\Engine\Bot\Sighting;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Event\Type\Met;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Tests\Support\Arena;
use Poka\Engine\Tests\Support\Scenario;
use Poka\Engine\Tests\Support\ScriptedRandom;
use Poka\Engine\World\World;

/**
 * Проверки из правила 24.
 */
final class OrderAdvisorTest extends TestCase
{
    private const TICK = 138;

    #[TestDox('Столица найдена и пуста, у нас трое — «Взять столицу» есть, «Искать столицу» нет')]
    public function testEmptyCapitalCanBeTaken(): void
    {
        $world = Scenario::world(['FWFRF', 'FFFRF', 'FFVRF', 'FFFCF', 'FFFFF']);
        $band = Scenario::band(new Cell(0, 0), 100, 100, 100);
        Arena::knowAll($band, $world);
        $band->knowledge()->learnCapital(new Cell(3, 3), 0);

        $kinds = self::kinds(self::advise($band, $world, new PublicInfo(null, false, [])));

        self::assertContains(IdeaKind::Take, $kinds);
        self::assertNotContains(IdeaKind::SeekCapital, $kinds);
    }

    #[TestDox('Мы держатель, город в блокаде, люди изранены — «Держать столицу» с риском голода и «Отлежаться и лечиться»')]
    public function testHolderUnderBlockade(): void
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFCFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(2, 2), 40, 40, 100);
        $band->knowledge()->learnCapital(new Cell(2, 2), 0);

        $ideas = self::advise($band, $world, new PublicInfo(0, true, []));

        self::assertSame([IdeaKind::Hold, IdeaKind::Rest], self::kinds($ideas));
        self::assertSame(Risk::Hunger, $ideas[0]->risk);
        self::assertSame([], $ideas[1]->steps);
    }

    #[TestDox('Никто не ходит по известным дорогам — засады на дороге нет; видели чужих у дороги — есть, и сила сказана')]
    public function testAmbushOnlyWhereSomeoneWalks(): void
    {
        $world = Scenario::world(['FFFRF', 'FFFRF', 'FFVRF', 'FFFRF', 'FFFRF']);
        $band = Scenario::band(new Cell(0, 2), 100, 100, 100);
        Arena::knowAll($band, $world);
        $nobody = new PublicInfo(null, false, []);

        self::assertNotContains(IdeaKind::RoadAmbush, self::kinds(self::advise($band, $world, $nobody)));

        $seen = [new Sighting(self::TICK - 10, 3, new Cell(4, 4), 5, true)];
        $ambush = self::find(self::advise($band, $world, $nobody, $seen), IdeaKind::RoadAmbush);
        self::assertSame(Risk::StrongerAmbush, $ambush->risk);
        self::assertSame(3, $ambush->band);
        self::assertEquals(new OrderStep(StepTarget::place(new Cell(3, 3)), Action::Ambush, Deadline::Evening), $ambush->steps[0]);
    }

    #[TestDox('Встреча старше суток в счёт не идёт: засады нет')]
    public function testOldSightingsAreForgotten(): void
    {
        $world = Scenario::world(['FFFRF', 'FFFRF', 'FFVRF', 'FFFRF', 'FFFRF']);
        $band = Scenario::band(new Cell(0, 2), 100, 100, 100);
        Arena::knowAll($band, $world);
        $seen = [new Sighting(self::TICK - 145, 3, new Cell(4, 4), 5, true)];

        self::assertNotContains(IdeaKind::RoadAmbush, self::kinds(self::advise($band, $world, new PublicInfo(null, false, []), $seen)));
    }

    #[TestDox('Подходит больше пяти — остаются пять самых разных по выгоде, в порядке таблицы (в сценарии все деревни — торги)')]
    public function testFiveMostVaried(): void
    {
        $world = Scenario::world(['FWFRF', 'FFFRF', 'FFVRF', 'FFFRF', 'FFFRF']);
        $band = Scenario::band(new Cell(0, 2), 60, 60, 60);
        $band->changeSilver(400);
        Arena::knowAll($band, $world);
        $band->knowledge()->hearWords(new Cell(2, 2));
        $sold = [(new Cell(2, 2))->key() => 30.0];
        $seen = [new Sighting(self::TICK - 10, 3, new Cell(4, 4), 2, false)];

        $kinds = self::kinds(self::advise($band, $world, new PublicInfo(null, false, $sold), $seen));

        self::assertSame([IdeaKind::Hunt, IdeaKind::Sell, IdeaKind::SeekCapital, IdeaKind::RoadAmbush, IdeaKind::Hire], $kinds);
    }

    #[TestDox('Набрать людей — столько, на скольких хватит серебра сверх жалованья, до трёх')]
    public function testHireAsManyAsAffordable(): void
    {
        $world = Scenario::world(['FFFFF', 'FFFFF', 'FFVFF', 'FFFFF', 'FFFFF']);
        $band = Scenario::band(new Cell(2, 2), 100, 100, 100);
        // Жалованье 15, запас найма 10, двое — 50 и 100; после найма останется 25 — меньше двух вечеров.
        $band->changeSilver(15 + 10 + 50 + 100);
        Arena::knowAll($band, $world);

        $hire = self::find(self::advise($band, $world, new PublicInfo(null, false, [])), IdeaKind::Hire);

        self::assertEquals([new OrderStep(StepTarget::place(new Cell(2, 2)), Action::SellAndHire, count: 2)], $hire->steps);
        self::assertSame(Risk::OneEvening, $hire->risk);
    }

    #[TestDox('Весь сезон ботов: каждый вечер каждый замысел каждой дружины — годный наказ, и замыслов не больше пяти')]
    public function testIdeasAreValidOrdersAllSeason(): void
    {
        $game = SeasonBuilder::build(new Balance(), 46, SeededRandom::fromSeed(46)->shuffle(BotStyles::all()));
        $validator = new OrderValidator();
        $seen = [];
        $kinds = [];
        for ($evening = self::TICK; $evening < $game->balance()->seasonTicks(); $evening += $game->balance()->ticksPerDay) {
            foreach ($game->advanceTo($evening) as $event) {
                if ($event instanceof Met) {
                    $seen[$event->bandId][] = new Sighting($event->tick(), $event->otherId, $event->cell, $event->otherPeople, $event->stronger);
                }
            }
            foreach ($game->bands() as $band) {
                if ($band->isEmpty()) {
                    continue;
                }
                $view = new BandView($band, $game->world(), $game->balance(), $game->clock()->day());
                $ideas = (new OrderAdvisor())->advise($view, PublicInfo::of($game->world()), $seen[$band->id()] ?? [], $evening, SeededRandom::fromSeed($evening));
                self::assertLessThanOrEqual(5, \count($ideas));
                foreach ($ideas as $idea) {
                    $validator->check(new Order(Nrav::Firm, $idea->steps), $band);
                    $kinds[$idea->kind->value] = true;
                }
            }
        }
        // Сезон должен показать замыслы почти всех видов, иначе проверка мало что видит.
        self::assertGreaterThanOrEqual(8, \count($kinds));
    }

    #[TestDox('Замысел ведёт туда же, куда бот этого стиля: промысел — хозяйственник, осада — осадник, держать — любой держатель')]
    public function testIdeasMatchBotStyles(): void
    {
        $game = SeasonBuilder::build(new Balance(), 46, SeededRandom::fromSeed(46)->shuffle(BotStyles::all()));
        $styles = ['промысел' => BotStyles::byName('хозяйственник'), 'осада' => BotStyles::byName('осадник'), 'держать' => BotStyles::byName('хозяйственник')];
        $compared = [];
        for ($evening = self::TICK; $evening < $game->balance()->seasonTicks(); $evening += $game->balance()->ticksPerDay) {
            $game->advanceTo($evening);
            foreach ($game->bands() as $band) {
                $view = new BandView($band, $game->world(), $game->balance(), $game->clock()->day());
                $info = PublicInfo::of($game->world());
                foreach ((new OrderAdvisor())->advise($view, $info, [], $evening, SeededRandom::fromSeed($evening)) as $idea) {
                    $style = $styles[$idea->kind->value] ?? null;
                    $bot = $style?->order($view, $info, SeededRandom::fromSeed($evening));
                    // Бот выбирает и по другим приметам: сравниваем, когда он взялся за то же дело.
                    foreach (null === $bot ? [] : $bot->steps as $step) {
                        if ($step->action === $idea->steps[0]->action) {
                            self::assertEquals($step->target, $idea->steps[0]->target, "{$idea->kind->value}, дружина {$band->id()}, тик {$evening}");
                            $compared[$idea->kind->value] = true;
                        }
                    }
                }
            }
        }
        self::assertCount(3, $compared);
    }

    /**
     * @param list<Sighting> $seen
     *
     * @return list<PlanIdea>
     */
    private static function advise(Band $band, World $world, PublicInfo $info, array $seen = []): array
    {
        return (new OrderAdvisor())->advise(new BandView($band, $world, new Balance(mapSize: $world->size()), 2), $info, $seen, self::TICK, new ScriptedRandom());
    }

    /**
     * @param list<PlanIdea> $ideas
     *
     * @return list<IdeaKind>
     */
    private static function kinds(array $ideas): array
    {
        return array_map(static fn (PlanIdea $idea): IdeaKind => $idea->kind, $ideas);
    }

    /** @param list<PlanIdea> $ideas */
    private static function find(array $ideas, IdeaKind $kind): PlanIdea
    {
        foreach ($ideas as $idea) {
            if ($idea->kind === $kind) {
                return $idea;
            }
        }
        self::fail("Нет замысла «{$kind->value}».");
    }
}
