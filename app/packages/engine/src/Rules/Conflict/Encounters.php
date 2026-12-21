<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Conflict;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\AttackIntent;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Decision\Intent\DemandIntent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Decision\Intent\TollKind;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Escaped;
use Poka\Engine\Event\Type\TollPaid;
use Poka\Engine\Event\Type\TollRefused;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Rules\Nrav\NravBehaviours;
use Poka\Engine\Rules\Nrav\Response;
use Poka\Engine\World\World;

/**
 * Фаза встреч: нападения и требования платы. Правила 14, 16–18.
 */
final readonly class Encounters
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private RandomSource $random,
        private NravBehaviours $nravs,
        private Loot $loot,
        private Battle $battle,
        private EventLog $events,
    ) {
    }

    /** Порядок — жребий, но засадные бьют первыми. */
    public function resolve(TickContext $ctx): void
    {
        $aggressive = [];
        foreach ($ctx->intents() as $bandId => $intent) {
            if ($intent instanceof AttackIntent || $intent instanceof DemandIntent) {
                $aggressive[] = [$bandId, $intent];
            }
        }
        $aggressive = $this->random->shuffle($aggressive);
        $first = array_values(array_filter($aggressive, static fn (array $pair): bool => $ctx->wasHidden($pair[0])));
        $rest = array_values(array_filter($aggressive, static fn (array $pair): bool => !$ctx->wasHidden($pair[0])));
        foreach ([...$first, ...$rest] as [$bandId, $intent]) {
            $this->meet($ctx->game->band($bandId), $intent, $ctx);
        }
    }

    private function meet(Band $attacker, AttackIntent|DemandIntent $intent, TickContext $ctx): void
    {
        $target = $ctx->game->band($intent->targetId);
        if ($ctx->isEngaged($attacker->id()) || $ctx->isEngaged($target->id()) || $attacker->isEmpty() || $target->isEmpty() || $target->isMoving()) {
            return;
        }
        $mode = $intent instanceof AttackIntent ? $intent->mode : AttackMode::Plain;
        $duty = $intent instanceof DemandIntent && TollKind::Duty === $intent->kind;
        $capital = $this->world->capital()->cell();
        $distance = $attacker->pos()->cheb($target->pos());
        if ($distance > 0) {
            $reaches = AttackMode::Sortie === $mode || AttackMode::Ambush === $mode || $duty;
            $near = $distance <= 1 && AttackMode::Storm !== $mode;
            if (!($reaches && $distance <= $this->balance->ambushReach) && !$near) {
                return;
            }
            if ($near && AttackMode::Sortie !== $mode && $intent instanceof AttackIntent && !$target->pos()->equals($capital)) {
                $attacker->stepTo($target->pos());
            }
        }
        if ($intent instanceof AttackIntent && $ctx->wasHidden($attacker->id()) && $ctx->arrived($target->id())) {
            $mode = AttackMode::Ambush;
        }
        if (AttackMode::Ambush === $mode && !$attacker->pos()->equals($target->pos())) {
            // Засада выскакивает на дорогу.
            $attacker->stepTo($target->pos());
        }

        $own = $ctx->intentOf($target->id());
        $fightsBack = $own instanceof AttackIntent && $own->targetId === $attacker->id();
        $flees = $own instanceof MoveIntent && $own->flight;
        if (!$flees && !$fightsBack) {
            $response = $this->nravs->of($target->nrav())->respond($target, $attacker);
            $flees = Response::TryFlee === $response;
            $fightsBack = Response::Fight === $response;
        }
        $holder = $target->pos()->equals($capital) && $this->world->capital()->holderId() === $target->id();
        if ($holder) {
            // Из столицы не убежишь и не откупишься: стоят на стенах.
            $flees = false;
        }
        if ($flees && AttackMode::Ambush !== $mode && $this->escapes($target, $attacker)) {
            $this->events->record(new Escaped($ctx->tick, $target->id(), $attacker->id()));

            return;
        }
        if ($intent instanceof DemandIntent) {
            $ownAttack = $own instanceof AttackIntent && $own->targetId === $attacker->id();
            if (Nrav::Firm !== $target->nrav() && !$ownAttack && !$holder) {
                $this->pay($target, $attacker, $intent->kind, $ctx);

                return;
            }
            $this->events->record(new TollRefused($ctx->tick, $target->id(), $attacker->id(), $intent->kind));
        }
        $this->battle->fight($attacker, $target, $mode, $ctx);
    }

    private function escapes(Band $target, Band $attacker): bool
    {
        $chance = $target->size() >= $attacker->size() ? $this->balance->fleeChanceEven : $this->balance->fleeChanceOutnumbered;
        if ($target->isStealthy()) {
            $chance += $this->balance->stealthFleeBonus;
        }

        return $this->random->float() < $chance;
    }

    private function pay(Band $payer, Band $collector, TollKind $kind, TickContext $ctx): void
    {
        [$furs, $silver] = TollKind::Mzda === $kind
            ? $this->loot->take($payer, $collector, $this->balance->mzdaFurs, $this->balance->mzdaSilver, $this->balance->tollMin)
            : $this->loot->take($payer, $collector, $this->balance->dutyFurs, $this->balance->dutySilver, $this->balance->tollMin);
        $collector->memory()->rememberPayment($payer->id(), $ctx->tick);
        $ctx->engage($collector->id(), $payer->id());
        $this->events->record(new TollPaid($ctx->tick, $payer->id(), $collector->id(), $kind, $furs, $silver));
    }
}
