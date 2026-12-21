<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\BlockadeChanged;
use Poka\Engine\Event\Type\CapitalTaken;
use Poka\Engine\Event\Type\TynBuilt;
use Poka\Engine\Event\Type\WallsBurned;
use Poka\Engine\Rules\Capital\CapitalIncome;
use Poka\Engine\Rules\Capital\RoadPosts;
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\Rules\Economy\Healing;
use Poka\Engine\Rules\Life\Starvation;

/**
 * 9. Столица и здоровье: осада, посты и блокада, заживление, занятие пустого города, слава и дань, голод и холод.
 */
final readonly class CapitalPhase implements TickPhase
{
    public function __construct(
        private Balance $balance,
        private Siege $siege,
        private RoadPosts $roadPosts,
        private Healing $healing,
        private CapitalIncome $income,
        private Starvation $starvation,
        private EventLog $events,
    ) {
    }

    public function run(TickContext $ctx): void
    {
        $game = $ctx->game;
        $capital = $game->world()->capital();
        $bands = $game->bands();
        $holderId = $capital->holderId();
        $holder = null === $holderId ? null : $game->band($holderId);

        $besiegers = $this->siege->besiegers($bands);
        foreach ($bands as $band) {
            if (!\in_array($band, $besiegers, true)) {
                $band->leaveWalls();
            } elseif (!$band->standUnderWalls($ctx->tick) && null !== $holder && $ctx->tick - $band->siegeSince() === $this->balance->tynTicks) {
                $this->events->record(new TynBuilt($ctx->tick, $band->id(), $holder->id()));
            }
        }
        $besieged = null !== $holder && [] !== $besiegers
            && array_sum(array_map(static fn (Band $band): float => $band->strength(), $besiegers)) >= $this->balance->siegeRatio * $holder->strength();
        $wasBlockaded = $capital->isBlockaded();
        $posts = [];
        $blockade = false;
        if (null !== $holder && $holder->pos()->equals($capital->cell()) && !$holder->isMoving() && [] !== $game->world()->roads()->routes()) {
            $posts = array_values(array_filter($bands, fn (Band $band): bool => $band !== $holder && !$band->isMoving() && $this->roadPosts->isPost($band)));
            $blockade = $this->roadPosts->blockade($posts);
        }
        $capital->setSiege($besieged, $blockade, array_map(static fn (Band $band): int => $band->id(), $posts));
        if ($blockade !== $wasBlockaded) {
            $this->events->record(new BlockadeChanged($ctx->tick, $blockade, $capital->holderId(), $capital->roadPosts()));
        }

        foreach ($bands as $band) {
            if ($band->isEmpty()) {
                continue;
            }
            $this->mend($band, $besiegers, $ctx);
            if ($band->pos()->equals($capital->cell()) && !$band->isMoving() && null === $capital->holderId() && $capital->isFound()) {
                $capital->seize($band->id());
                $this->events->record(new CapitalTaken($ctx->tick, $band->id(), null));
            }
        }

        $holderId = $capital->holderId();
        if (null === $holderId) {
            return;
        }
        $holder = $game->band($holderId);
        if (!$this->siege->isDefender($holder)) {
            $capital->release();

            return;
        }
        $this->income->share(
            $holder,
            $besieged ? $besiegers : [],
            array_values(array_filter($bands, fn (Band $band): bool => $band !== $holder && $this->roadPosts->isPost($band))),
            $ctx,
        );
        if ($capital->isStarving()) {
            $this->starvation->suffer($holder, $this->balance->siegeHunger, 'голод', $ctx->tick);
        }
        if (!$besieged) {
            $capital->liftSiege();

            return;
        }
        foreach ($besiegers as $band) {
            $this->starvation->suffer($band, $this->balance->siegeCold, 'холод', $ctx->tick);
        }
        if (0 === $capital->continueSiege() % $this->balance->wallBurnTicks && $capital->walls() > 0) {
            $capital->lowerWalls();
            $this->events->record(new WallsBurned($ctx->tick, $capital->walls()));
        }
    }

    /**
     * Лагерь лечит быстрее, лечение уже прошло в мирных делах. Само не заживает у держателя голодающего города
     * и у осаждающих на холоде.
     *
     * @param list<Band> $besiegers
     */
    private function mend(Band $band, array $besiegers, TickContext $ctx): void
    {
        $capital = $ctx->game->world()->capital();
        if (Activity::Camping === $band->activity()) {
            $this->healing->camp($band);
        } elseif (Activity::Healing !== $band->activity()
            && !($capital->isStarving() && $capital->holderId() === $band->id() && $band->pos()->equals($capital->cell()))
            && !($capital->isBesieged() && \in_array($band, $besiegers, true))) {
            $this->healing->mend($band);
        }
    }
}
