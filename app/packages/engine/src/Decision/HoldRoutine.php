<?php

declare(strict_types=1);

namespace Poka\Engine\Decision;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Grudge;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\LeftCity;
use Poka\Engine\Rules\Movement\FleeCell;
use Poka\Engine\World\World;

/**
 * Распорядок держателя в столице. Правило 20.
 */
final readonly class HoldRoutine
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Routines $routines,
        private FleeCell $fleeCell,
        private EventLog $events,
    ) {
    }

    public function decide(Band $band, TickContext $ctx): Intent
    {
        $capital = $this->world->capital();
        if ($capital->isStarving() && $band->averageHealth() < $this->balance->hungryLeaveHealth) {
            $leave = $this->leave($band, $ctx);
            if (null !== $leave) {
                return $leave;
            }
        }
        if ($capital->isBesieged()) {
            $sortie = $this->routines->sortie($band, $ctx);
            if (null !== $sortie) {
                return $sortie;
            }
        }
        // Раненых лечат в городе: уводить людей из столицы воевода сам не станет.
        if ($band->averageHealth() < $this->balance->woundedHealth) {
            $heal = $this->routines->heal($band);
            if ($heal instanceof StayIntent) {
                return $heal;
            }
        }
        if ($band->size() < $this->balance->maxPeople && !$capital->isStarving()) {
            $hire = $this->routines->hire($band);
            if ($hire instanceof StayIntent) {
                return $hire;
            }
        }
        // Начатый венец доводят; новый начинают, только если есть на что.
        if (null !== $band->wallWork()) {
            $walls = $this->routines->buildWalls();
            if (null !== $walls) {
                return $walls;
            }
        }
        if ($band->freeSilver($this->balance) >= $this->balance->richSilver) {
            $walls = $this->routines->buildWalls();
            if (null !== $walls) {
                $band->setWallWork($this->balance->wallWork);

                return $walls;
            }
        }

        return new StayIntent(Activity::Holding);
    }

    /**
     * Голодающий город: уйти прочь от осаждающих и постов. Обидчиком запоминают сильнейшего из них.
     * Уйти некуда — остаются на стенах.
     */
    private function leave(Band $band, TickContext $ctx): ?Intent
    {
        $posts = $this->world->capital()->roadPosts();
        $capital = $this->world->capital()->cell();
        $threats = array_values(array_filter($ctx->game->bands(), static fn (Band $other): bool => $other !== $band
            && !$other->isEmpty() && !$other->isMoving()
            && ((Activity::Sieging === $other->activity() && 1 === $other->pos()->manh($capital)) || \in_array($other->id(), $posts, true))));
        if ([] === $threats) {
            return null;
        }
        $to = $this->fleeCell->choose($band, array_map(static fn (Band $other) => $other->pos(), $threats));
        if (null === $to) {
            return null;
        }
        $strongest = $threats[0];
        foreach ($threats as $threat) {
            if ($threat->strength() > $strongest->strength()) {
                $strongest = $threat;
            }
        }
        $band->memory()->holdGrudge(new Grudge($strongest->id(), $ctx->tick));
        $this->events->record(new LeftCity($ctx->tick, $band->id(), $this->world->capital()->isBesieged() ? 'осада' : 'блокада', $band->averageHealth()));

        return new MoveIntent([$to], Activity::LeavingCity, true);
    }
}
