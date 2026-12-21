<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Conflict;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\GlorySource;
use Poka\Engine\Band\Grudge;
use Poka\Engine\Band\Transit;
use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\BattleFought;
use Poka\Engine\Event\Type\CapitalTaken;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\Rules\Capital\Siege;
use Poka\Engine\Rules\Life\Wipe;
use Poka\Engine\Rules\Life\WipeReason;
use Poka\Engine\World\World;

/**
 * Бой двух дружин: исход, раны, слава, добыча, отступление. Правило 15.
 */
final readonly class Battle
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private RandomSource $random,
        private Siege $siege,
        private Loot $loot,
        private Wipe $wipe,
        private EventLog $events,
    ) {
    }

    public function fight(Band $attacker, Band $defender, AttackMode $mode, TickContext $ctx): void
    {
        $tick = $ctx->tick;
        $capital = $this->world->capital();
        $holderAtHome = $defender->pos()->equals($capital->cell()) && $capital->holderId() === $defender->id();
        $sa = $attacker->strength();
        $sd = $defender->strength();
        if (AttackMode::Ambush === $mode) {
            $sa *= $this->balance->ambushBonus;
        }
        if (AttackMode::Storm === $mode || ($holderAtHome && AttackMode::Sortie !== $mode)) {
            $sd *= $this->siege->wallFactor();
        }
        if (AttackMode::Sortie === $mode && $this->siege->hasTyn($defender, $tick)) {
            $sd *= $this->balance->tynBonus;
        }
        $power = $this->balance->battlePower;
        $chance = $sa + $sd > 0 ? $sa ** $power / ($sa ** $power + $sd ** $power) : 0.5;
        $attackerWins = $this->random->float() < $chance;
        [$winner, $loser] = $attackerWins ? [$attacker, $defender] : [$defender, $attacker];

        $fallen = [];
        $fallen[$winner->id()] = $this->wound($winner, $this->balance->winDamageMin, $this->balance->winDamageMax);
        $fallen[$loser->id()] = $this->wound($loser, $this->balance->loseDamageMin, $this->balance->loseDamageMax);
        $loser->memory()->rememberDefeat($winner->id(), $tick);

        $winner->glory()->earn(GlorySource::Victories, (int) ($this->balance->victoryGlory * $ctx->dayMultiplier()));
        $share = AttackMode::Ambush === $mode && $attackerWins ? $this->balance->gloryTakeAmbush : $this->balance->gloryTake;
        $taken = (int) ($loser->glory()->total() * $share);
        $loser->glory()->lose($taken);
        $winner->glory()->earn(GlorySource::Taken, $taken);

        if (!$winner->isEmpty()) {
            $ambushed = AttackMode::Ambush === $mode && $loser === $defender;
            $this->loot->take(
                $loser,
                $winner,
                $ambushed ? $this->balance->ambushLootFurs : $this->balance->lootFurs,
                $ambushed ? $this->balance->ambushLootSilver : $this->balance->lootSilver,
            );
        }
        $ctx->engage($attacker->id(), $defender->id());
        $attacker->comeOut();
        $defender->comeOut();
        $this->events->record(new BattleFought(
            $tick,
            $attacker->id(),
            $defender->id(),
            $winner->id(),
            $attacker->pos(),
            $chance,
            $mode,
            $fallen,
            $taken,
            $attacker->size(),
            $defender->size(),
        ));

        if (AttackMode::Storm === $mode && $attackerWins) {
            $capital->lowerWalls();
        }
        if ($holderAtHome && $attackerWins && AttackMode::Sortie !== $mode) {
            if ($attacker->isEmpty()) {
                $capital->release();
            } else {
                $capital->seize($attacker->id());
                $this->events->record(new CapitalTaken($tick, $attacker->id(), $defender->id()));
            }
        }
        foreach ([$attacker, $defender] as $band) {
            if ($band->isEmpty()) {
                $this->wipe->apply($band, $tick, WipeReason::Beaten, ($band === $loser ? $winner : $loser)->id());
            }
        }
        $this->retreat($loser, $winner, $mode, $tick);
    }

    /** @return list<string> имена погибших */
    private function wound(Band $band, float $min, float $max): array
    {
        foreach ($band->people() as $person) {
            $person->hurt($this->random->uniform($min, $max));
        }

        return $band->removeDead();
    }

    /** Проигравший уходит туда, откуда пришёл, обычным ходом; держатель после вылазки остаётся за стенами. */
    private function retreat(Band $loser, Band $winner, AttackMode $mode, int $tick): void
    {
        $back = $loser->prev();
        if ((AttackMode::Sortie === $mode && $loser->pos()->equals($this->world->capital()->cell()))
            || $loser->isEmpty() || null === $back || $back->equals($loser->pos())) {
            return;
        }
        $loser->setOut(Transit::retreat($back, $this->world->terrain($back)));
        $loser->busyWith(Activity::Retreating);
        $loser->memory()->holdGrudge(new Grudge($winner->id(), $tick));
        $loser->setWallWork(null);
        $loser->comeOut();
    }
}
