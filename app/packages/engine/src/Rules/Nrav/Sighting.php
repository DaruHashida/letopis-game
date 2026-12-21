<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Band\Grudge;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\MoveIntent;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Rules\Movement\FleeCell;

/**
 * Общее для нравов при встрече: от кого бежать и на кого можно идти.
 */
final readonly class Sighting
{
    public function __construct(
        private Balance $balance,
        private FleeCell $fleeCell,
    ) {
    }

    /**
     * Самый сильный из видимых, если он сильнее нас больше чем в $ratio раз.
     *
     * @param list<Band> $visible
     */
    public function threat(Band $band, array $visible, float $ratio): ?Band
    {
        $strongest = null;
        foreach ($visible as $other) {
            if (null === $strongest || $other->strength() > $strongest->strength()) {
                $strongest = $other;
            }
        }

        return null !== $strongest && $strongest->strength() > $ratio * $band->strength() ? $strongest : null;
    }

    /**
     * Обидчик запоминается, даже если уйти некуда.
     *
     * @param non-empty-list<Band> $visible
     */
    public function flee(Band $band, Band $threat, array $visible, int $tick): ?Intent
    {
        $band->memory()->holdGrudge(new Grudge($threat->id(), $tick));
        $to = $this->fleeCell->choose($band, array_map(static fn (Band $other) => $other->pos(), $visible));

        return null === $to ? null : new MoveIntent([$to], Activity::Fleeing, true);
    }

    /**
     * Видимые, кроме тех, кто платил нам за последние сутки и кто побил нас за последние сутки.
     *
     * @param list<Band> $visible
     *
     * @return list<Band>
     */
    public function prey(Band $band, array $visible, int $tick): array
    {
        return array_values(array_filter($visible, fn (Band $other): bool => $this->paidLongAgo($band, $other, $tick) && !$this->isFreshWound($band, $other, $tick)));
    }

    public function isFreshWound(Band $band, Band $other, int $tick): bool
    {
        return $tick - ($band->memory()->beatenBy($other->id()) ?? -1_000_000_000) < $this->balance->ticksPerDay;
    }

    public function paidLongAgo(Band $collector, Band $payer, int $tick): bool
    {
        return $tick - ($collector->memory()->paidBy($payer->id()) ?? -999) > $this->balance->ticksPerDay;
    }

    /**
     * @param list<Band> $bands
     *
     * @return Band|null самый слабый; при равной силе — меньший id
     */
    public static function weakest(array $bands): ?Band
    {
        $weakest = null;
        foreach ($bands as $band) {
            if (null === $weakest || $band->strength() < $weakest->strength()) {
                $weakest = $band;
            }
        }

        return $weakest;
    }
}
