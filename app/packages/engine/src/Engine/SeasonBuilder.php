<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Bot\Bots;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Decision\HoldRoutine;
use Poka\Engine\Decision\PlanFollower;
use Poka\Engine\Decision\Routines;
use Poka\Engine\Decision\Rule\AfterOrder;
use Poka\Engine\Decision\Rule\FollowOrder;
use Poka\Engine\Decision\Rule\InTrouble;
use Poka\Engine\Decision\Rule\NravReaction;
use Poka\Engine\Decision\Rule\SelfHeal;
use Poka\Engine\Decision\Step\AskStep;
use Poka\Engine\Decision\Step\CapitalStep;
use Poka\Engine\Decision\Step\ExploreStep;
use Poka\Engine\Decision\Step\HireStep;
use Poka\Engine\Decision\Step\HuntStep;
use Poka\Engine\Decision\Step\PostStep;
use Poka\Engine\Decision\Step\RoadStep;
use Poka\Engine\Decision\Step\SellStep;
use Poka\Engine\Decision\Voevoda;
use Poka\Engine\Engine\Phase\AnnouncePhase;
use Poka\Engine\Engine\Phase\CapitalPhase;
use Poka\Engine\Engine\Phase\DecisionPhase;
use Poka\Engine\Engine\Phase\EncounterPhase;
use Poka\Engine\Engine\Phase\EveningPhase;
use Poka\Engine\Engine\Phase\HintPhase;
use Poka\Engine\Engine\Phase\MovementPhase;
use Poka\Engine\Engine\Phase\MytDayPhase;
use Poka\Engine\Engine\Phase\PeacefulPhase;
use Poka\Engine\Engine\Phase\VisibilityPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Rules\Capital\CapitalIncome;
use Poka\Engine\Rules\Capital\Discovery;
use Poka\Engine\Rules\Capital\RoadPosts;
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\Rules\Conflict\Battle;
use Poka\Engine\Rules\Conflict\Encounters;
use Poka\Engine\Rules\Conflict\Loot;
use Poka\Engine\Rules\Economy\Asking;
use Poka\Engine\Rules\Economy\Healing;
use Poka\Engine\Rules\Economy\Hiring;
use Poka\Engine\Rules\Economy\Hunting;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\Rules\Economy\MytCollector;
use Poka\Engine\Rules\Economy\Selling;
use Poka\Engine\Rules\Hazard\Dangers;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\Rules\Knowledge\Visibility;
use Poka\Engine\Rules\Life\Muster;
use Poka\Engine\Rules\Life\Respawn;
use Poka\Engine\Rules\Life\Starvation;
use Poka\Engine\Rules\Life\Upkeep;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Movement\Arrivals;
use Poka\Engine\Rules\Movement\Explorer;
use Poka\Engine\Rules\Movement\FleeCell;
use Poka\Engine\Rules\Movement\Pathfinder;
use Poka\Engine\Rules\Nrav\NravBehaviours;
use Poka\Engine\Rules\Nrav\Sighting;
use Poka\Engine\World\World;
use Poka\Engine\World\WorldGenerator;

/**
 * Собирает сезон: мир по сиду, дружины на стартах, правила и фазы тика.
 */
final class SeasonBuilder
{
    private const BOT_SEED_FACTOR = 7;

    /**
     * @param array<int, BotStyle> $bots    id дружины → стиль бота; остальные дружины — игроков
     * @param array<int, string>   $princes id дружины игрока → имя его князя
     */
    public static function build(Balance $balance, int $seed, array $bots = [], array $princes = []): Game
    {
        $random = SeededRandom::fromSeed($seed);
        $world = (new WorldGenerator($balance))->generate($random);
        $newcomers = new Newcomers($random);
        $bands = (new Muster($balance, $newcomers, new Reveal($balance, $world, new Market($balance))))->gather($world, $princes);

        // У ботов свой случай от зерна сезона (правило 23).
        $botRandom = SeededRandom::fromSeed($seed * self::BOT_SEED_FACTOR + 1);

        return self::assemble($balance, $world, $bands, $random, $newcomers, bots: [] === $bots ? null : new Bots($bots, $botRandom));
    }

    /**
     * Сезон из готового мира и дружин; часы — с тика $tick.
     *
     * @param list<Band> $bands     по id, id — номер в списке
     * @param Newcomers  $newcomers те, кто собирал дружины: они помнят, чьи имена уже заняты
     */
    public static function assemble(Balance $balance, World $world, array $bands, RandomSource $random, Newcomers $newcomers, int $tick = 0, ?Bots $bots = null): Game
    {
        $market = new Market($balance);
        $events = new EventLog();
        $runner = self::runner($balance, $world, $random, $newcomers, new Reveal($balance, $world, $market), $market, $events);

        return new Game($balance, $world, $bands, new Clock($balance, $tick), $random, $events, $runner, new OrderValidator(), $newcomers, $bots);
    }

    private static function runner(Balance $balance, World $world, RandomSource $random, Newcomers $newcomers, Reveal $reveal, Market $market, EventLog $events): TickRunner
    {
        $capital = $world->capital();
        $wipe = new Wipe($balance, $capital, $events);
        $pathfinder = new Pathfinder($balance);
        $fleeCell = new FleeCell($balance->mapSize);
        $sighting = new Sighting($balance, $fleeCell);
        $nravs = new NravBehaviours($balance, $sighting);
        $siege = new Siege($balance, $world);
        $hiring = new Hiring($balance, $world, $newcomers, $events);
        $asking = new Asking($balance, $world, $events);
        $healing = new Healing($balance);
        $loot = new Loot($balance);
        $routines = new Routines($balance, $world, $pathfinder, new Explorer($balance, $pathfinder), $hiring, $asking, $siege, $nravs, $sighting, $random, $events);
        $hold = new HoldRoutine($balance, $world, $routines, $fleeCell, $events);
        $postStep = new PostStep($routines);
        $capitalStep = new CapitalStep($balance, $world, $siege, $routines);
        $handlers = [
            Action::Hunt->value => new HuntStep($balance, $routines),
            Action::Sell->value => new SellStep($world),
            Action::SellAndHire->value => new HireStep($balance, $world, $hiring, $routines, $events),
            Action::Ask->value => new AskStep($routines),
            Action::Ambush->value => $postStep,
            Action::TollPost->value => $postStep,
            Action::Take->value => $capitalStep,
            Action::Siege->value => $capitalStep,
            Action::Hold->value => $capitalStep,
            Action::Explore->value => new ExploreStep($routines),
            Action::Go->value => new RoadStep($world, $pathfinder),
        ];
        $voevoda = new Voevoda([
            new InTrouble(),
            new SelfHeal($balance, $routines),
            new NravReaction($routines, $nravs),
            new FollowOrder(new PlanFollower($balance, $world, $routines, $hold, $handlers, $events)),
            new AfterOrder($routines, $hold),
        ]);
        $dangers = new Dangers($balance, $world, $random, $wipe, $events);

        return new TickRunner([
            new MytDayPhase($balance, $events),
            new EveningPhase($balance, new Upkeep($balance, $wipe, $events), new Respawn($balance, $newcomers, $events)),
            new HintPhase($balance, $events),
            new AnnouncePhase($events),
            new MovementPhase(new Arrivals($world, $reveal, $dangers, new Discovery($balance, $capital, $events), $events)),
            new VisibilityPhase($balance, new Visibility($balance, $capital, $random), $events),
            new DecisionPhase($voevoda),
            new EncounterPhase(new Encounters($balance, $world, $random, $nravs, $loot, new Battle($balance, $world, $random, $siege, $loot, $wipe, $events), $events)),
            new PeacefulPhase(
                $balance,
                $world,
                new Hunting($balance, $world, $random, $wipe, $events),
                new Selling($market, $events),
                $hiring,
                $healing,
                $asking,
                new MytCollector($balance),
                $events,
            ),
            new CapitalPhase($balance, $siege, new RoadPosts($balance, $world), $healing, new CapitalIncome($balance, $world, $events), new Starvation($wipe, $events), $events),
        ]);
    }
}
