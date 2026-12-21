<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Transit;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\WallsRaised;
use Poka\Engine\Rules\Economy\Asking;
use Poka\Engine\Rules\Economy\Healing;
use Poka\Engine\Rules\Economy\Hiring;
use Poka\Engine\Rules\Economy\Hunting;
use Poka\Engine\Rules\Economy\MytCollector;
use Poka\Engine\Rules\Economy\Selling;
use Poka\Engine\World\World;

/**
 * 8. Мирные дела — у тех, кто не был во встрече: выход в путь, промысел, торг, наём, лечение, расспросы, засада, застава, стены.
 */
final readonly class PeacefulPhase implements TickPhase
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Hunting $hunting,
        private Selling $selling,
        private Hiring $hiring,
        private Healing $healing,
        private Asking $asking,
        private MytCollector $myt,
        private EventLog $events,
    ) {
    }

    public function run(TickContext $ctx): void
    {
        foreach ($ctx->intents() as $bandId => $intent) {
            $band = $ctx->game->band($bandId);
            if ($ctx->isEngaged($bandId) || $band->isEmpty() || $band->isMoving()) {
                continue;
            }
            // Засада держится, пока её повторяют каждый тик.
            if ($intent instanceof StayIntent && $intent->hide) {
                $band->hide();
            } else {
                $band->comeOut();
            }
            if ($intent instanceof MoveIntent) {
                $next = $intent->next();
                $band->setOut(Transit::step($next, $this->world->terrain($next), $band->gait()));
                $band->busyWith($intent->activity);
            } elseif ($intent instanceof StayIntent) {
                $band->busyWith($intent->activity);
                $this->stay($band, $intent->activity, $ctx);
            } else {
                // Цель ушла или уже была во встрече.
                $band->busyWith(Activity::Standing);
            }
        }
    }

    private function stay(Band $band, Activity $activity, TickContext $ctx): void
    {
        $tick = $ctx->tick;
        match ($activity) {
            Activity::Hunting, Activity::BigGame => $this->hunting->hunt($band, Activity::BigGame === $activity, $tick),
            Activity::TollPost => $this->myt->collect($band, $ctx->game),
            Activity::Asking => $this->asking->ask($band, $tick),
            Activity::Selling => $this->selling->sell($band, $this->world->villageAt($band->pos()) ?? throw new \LogicException('Продают только в деревне.'), $tick),
            Activity::Healing => $this->healing->treat($band),
            Activity::Hiring => $this->hiring->hire($band, $tick),
            Activity::BuildingWalls => $this->buildWalls($band, $tick),
            default => null,
        };
    }

    /** Венец — 18 тиков работы; 40 серебра платят в первый тик. */
    private function buildWalls(Band $band, int $tick): void
    {
        $left = $band->wallWork() ?? $this->balance->wallWork;
        if ($left === $this->balance->wallWork) {
            $band->changeSilver(-$this->balance->wallCost);
        }
        --$left;
        if ($left > 0) {
            $band->setWallWork($left);

            return;
        }
        $capital = $this->world->capital();
        $capital->raiseWalls($this->balance->wallMax);
        $band->setWallWork(null);
        $this->events->record(new WallsRaised($tick, $band->id(), $capital->walls()));
    }
}
