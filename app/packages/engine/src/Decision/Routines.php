<?php

declare(strict_types=1);

namespace Poka\Engine\Decision;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\WallsSeen;
use Poka\Engine\Decision\Intent\AttackIntent;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Decision\Intent\DemandIntent;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Decision\Intent\TollKind;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\EmptyWood;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\Rules\Economy\Asking;
use Poka\Engine\Rules\Economy\Hiring;
use Poka\Engine\Rules\Movement\Explorer;
use Poka\Engine\Rules\Movement\Pathfinder;
use Poka\Engine\Rules\Nrav\NravBehaviours;
use Poka\Engine\Rules\Nrav\Sighting;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * Что воевода умеет делать сам: из этого собираются шаги наказа и распорядок держателя.
 * null — сейчас не сделать.
 */
final readonly class Routines
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Pathfinder $pathfinder,
        private Explorer $explorer,
        private Hiring $hiring,
        private Asking $asking,
        private Siege $siege,
        private NravBehaviours $nravs,
        private Sighting $sighting,
        private RandomSource $random,
        private EventLog $events,
    ) {
    }

    public function explore(Band $band, Side $side): ?Intent
    {
        $path = $this->explorer->path($band, $side);

        return null === $path ? null : new MoveIntent($path, Activity::Exploring);
    }

    /** Цели нет на карте дружины — идут через неизвестное. */
    public function goTo(Band $band, Cell $target, float $riskWeight, Activity $activity): ?Intent
    {
        $key = $target->key();

        return $this->walk($band, static fn (int $cell): bool => $cell === $key, $activity, true, $riskWeight);
    }

    /** Без денег на лечение и почти здоровым — не лечатся. В деревне и в своей сытой столице — лечение, иначе в деревню. */
    public function heal(Band $band): ?Intent
    {
        if ($band->averageHealth() >= $this->balance->healWorthHealth || $band->freeSilver($this->balance) < $band->size() * $this->balance->healCost) {
            return null;
        }
        $here = $this->world->terrain($band->pos());
        if (Terrain::Village === $here || (Terrain::Capital === $here && $this->holds($band) && !$this->world->capital()->isStarving())) {
            return new StayIntent(Activity::Healing);
        }

        return $this->toVillage($band, Activity::ToHealing);
    }

    public function hire(Band $band): ?Intent
    {
        $free = $band->freeSilver($this->balance);
        if ($band->size() >= $this->balance->maxPeople || $free < $this->balance->hireCost + $this->balance->hireReserve) {
            return null;
        }
        $here = $this->world->terrain($band->pos());
        $capital = $this->world->capital();
        if (Terrain::Capital === $here && $this->holds($band)) {
            if ($band->size() >= $this->balance->capitalHireMax) {
                return null;
            }

            return $capital->hiredToday() < 1 && !$capital->isStarving() ? new StayIntent(Activity::Hiring) : null;
        }
        $village = $this->world->villageAt($band->pos());
        if (null !== $village && $village->hiredToday() < $this->balance->hirePerVillageDay) {
            return $free < $this->hiring->price($village) + $this->balance->hireReserve ? null : new StayIntent(Activity::Hiring);
        }
        $pos = $band->pos()->key();

        return $this->toVillage($band, Activity::ToHiring, fn (int $key): bool => $key !== $pos
            && ($this->world->villageAt(Cell::fromKey($key))?->hiredToday() ?? 0) < $this->balance->hirePerVillageDay);
    }

    public function ask(Band $band): ?Intent
    {
        return $this->asking->canAsk($band) ? new StayIntent(Activity::Asking) : null;
    }

    /** Промысел здесь, если в лесу есть зверь; иначе — к ближнему лесу, который не знаем выбитым. */
    public function hunt(Band $band, bool $big, int $tick): ?Intent
    {
        $pos = $band->pos();
        $forest = $this->world->forest();
        if (Terrain::Forest === $this->world->terrain($pos)) {
            if ($forest->left($pos) > 0) {
                if ($band->furs() >= $this->balance->huntDoneShare * $band->capacity($this->balance)) {
                    return null;
                }

                return new StayIntent($big ? Activity::BigGame : Activity::Hunting);
            }
            if (!$band->knowledge()->isDepleted($pos)) {
                // Пришли в выбитый лес: узнали на месте.
                $band->knowledge()->markDepleted($pos);
                $last = $forest->lastHunter($pos);
                $this->events->record(new EmptyWood($tick, $band->id(), $pos, null !== $last && $last !== $band->id()));
            }
        }
        $knowledge = $band->knowledge();

        return $this->walk($band, static fn (int $key): bool => Terrain::Forest === ($knowledge->terrains()[$key] ?? null)
            && !$knowledge->isDepleted(Cell::fromKey($key)), Activity::ToForest);
    }

    /** Засада: в деревне и столице не спрячешься. Уже сидим — бьём проходящего, кого позволяет нрав. */
    public function ambush(Band $band, TickContext $ctx): ?Intent
    {
        if ($this->inSettlement($band)) {
            return null;
        }
        if ($band->isHidden()) {
            $behaviour = $this->nravs->of($band->nrav());
            $prey = array_filter(
                $this->passers($band, $ctx),
                fn (Band $passer): bool => !$this->sighting->isFreshWound($band, $passer, $ctx->tick) && $behaviour->ambushes($band, $passer),
            );
            $target = Sighting::weakest(array_values($prey));
            if (null !== $target) {
                return new AttackIntent($target->id(), AttackMode::Ambush);
            }
        }

        return new StayIntent(Activity::InAmbush, hide: true);
    }

    /** Застава: пошлину требуют с первого, кто заметно слабее и не платил нам за сутки. */
    public function tollPost(Band $band, TickContext $ctx): ?Intent
    {
        if ($this->inSettlement($band)) {
            return null;
        }
        foreach ($this->passers($band, $ctx) as $passer) {
            if ($band->strength() >= $this->balance->dutyRatio * $passer->strength() && $this->sighting->paidLongAgo($band, $passer, $ctx->tick)) {
                return new DemandIntent($passer->id(), TollKind::Duty);
            }
        }

        return new StayIntent(Activity::TollPost);
    }

    public function camp(Band $band): ?Intent
    {
        return $band->averageHealth() >= $this->balance->campUntilHealth ? null : new StayIntent(Activity::Camping);
    }

    /**
     * К столице; в ней — занять, а если там держатель — штурм или отход.
     * Недавно видели, что защитники сильнее, — без приказа на штурм не идут.
     */
    public function toCapital(Band $band, bool $storm, TickContext $ctx): ?Intent
    {
        if (!$band->knowledge()->capitalKnown()) {
            return null;
        }
        $capital = $this->world->capital();
        $cell = $capital->cell();
        $atCapital = $band->pos()->equals($cell);
        if ($atCapital && $this->holds($band)) {
            return new StayIntent(Activity::Holding);
        }
        $tick = $ctx->tick;
        $seen = $band->knowledge()->wallsSeen();
        if (!$storm && !$atCapital && null !== $seen && $tick - $seen->tick < $this->balance->ticksPerDay
            && null !== $capital->holderId() && !$this->holds($band) && $band->strength() < $this->balance->stormRatio * $seen->need) {
            return null;
        }
        if ($atCapital) {
            $holder = $this->siege->defender($ctx->game);
            if (null !== $holder && $holder !== $band) {
                $need = $holder->strength() * $this->siege->wallFactor();
                $band->knowledge()->rememberWalls(new WallsSeen($tick, $need));
                if ($storm || $band->strength() >= $this->balance->stormRatio * $need) {
                    return new AttackIntent($holder->id(), AttackMode::Storm);
                }
                $back = $band->prev();

                return null === $back || $back->equals($band->pos()) ? null : new MoveIntent([$back], Activity::FromWalls);
            }

            return new StayIntent($this->holds($band) ? Activity::Holding : Activity::Occupying);
        }

        return $this->goTo($band, $cell, $this->balance->capitalRiskWeight, $storm ? Activity::ToStorm : Activity::ToCapital);
    }

    /** Встать под стены чужой столицы: в клетку по кресту от неё. */
    public function siege(Band $band): ?Intent
    {
        $capital = $this->world->capital();
        if (!$band->knowledge()->capitalKnown() || null === $capital->holderId() || $this->holds($band)) {
            return null;
        }
        $spots = [];
        foreach ($capital->cell()->neighbours4($this->world->size()) as $cell) {
            if ($this->world->terrain($cell)->passable() && !$band->knowledge()->isKnownDanger($cell)) {
                $spots[$cell->key()] = true;
            }
        }
        if (isset($spots[$band->pos()->key()])) {
            return new StayIntent(Activity::Sieging);
        }

        return $this->walk($band, static fn (int $key): bool => isset($spots[$key]), Activity::ToSiege, true, $this->balance->capitalRiskWeight);
    }

    /** Новый венец начинают, только если есть на что; начатый доводят. */
    public function buildWalls(Band $band): ?Intent
    {
        if (!$this->holdsHere($band) || $this->world->capital()->walls() >= $this->balance->wallMax) {
            return null;
        }
        if (null === $band->wallWork() && $band->freeSilver($this->balance) < $this->balance->wallCost) {
            return null;
        }

        return new StayIntent(Activity::BuildingWalls);
    }

    /** Вылазка на самого слабого осаждающего, если мы сильнее его в 1,2 раза. */
    public function sortie(Band $band, TickContext $ctx): ?Intent
    {
        if (!$this->holdsHere($band)) {
            return null;
        }
        $target = null;
        foreach ($this->siege->besiegers($ctx->game->bands(), $band) as $besieger) {
            if (null === $target || $this->siege->sortieStrength($besieger, $ctx->tick) < $this->siege->sortieStrength($target, $ctx->tick)) {
                $target = $besieger;
            }
        }
        if (null === $target || $band->strength() < $this->balance->sortieEdge * $this->siege->sortieStrength($target, $ctx->tick)) {
            return null;
        }

        return new AttackIntent($target->id(), AttackMode::Sortie);
    }

    public function holdStill(Band $band): ?Intent
    {
        return $this->holdsHere($band) ? new StayIntent(Activity::Holding) : null;
    }

    public function holds(Band $band): bool
    {
        return $this->world->capital()->holderId() === $band->id();
    }

    public function holdsHere(Band $band): bool
    {
        return $this->holds($band) && $band->pos()->equals($this->world->capital()->cell());
    }

    /**
     * Чужие, что вошли в этом тике в клетку в двух шагах: их видит засада и застава. Скрытный может пройти незамеченным.
     *
     * @return list<Band>
     */
    private function passers(Band $band, TickContext $ctx): array
    {
        $passers = [];
        foreach ($ctx->game->bands() as $other) {
            if ($other === $band || $other->isEmpty() || $other->isMoving() || !$ctx->arrived($other->id())
                || $other->pos()->cheb($band->pos()) > $this->balance->ambushReach) {
                continue;
            }
            if ($other->isStealthy() && $this->random->float() > $this->balance->stealthNotice) {
                continue;
            }
            $passers[] = $other;
        }

        return $passers;
    }

    private function inSettlement(Band $band): bool
    {
        $here = $this->world->terrain($band->pos());

        return Terrain::Village === $here || Terrain::Capital === $here;
    }

    /** @param (callable(int): bool)|null $also ещё условие на деревню */
    private function toVillage(Band $band, Activity $activity, ?callable $also = null): ?Intent
    {
        $terrain = $band->knowledge()->terrains();

        return $this->walk($band, static fn (int $key): bool => Terrain::Village === ($terrain[$key] ?? null) && (null === $also || $also($key)), $activity);
    }

    /** @param callable(int): bool $isGoal */
    private function walk(Band $band, callable $isGoal, Activity $activity, bool $throughUnknown = false, float $riskWeight = 0.0): ?Intent
    {
        $found = $this->pathfinder->find($band->knowledge(), $band->pos(), $isGoal, $throughUnknown, $riskWeight);

        return null === $found ? null : new MoveIntent($found['path'], $activity);
    }
}
