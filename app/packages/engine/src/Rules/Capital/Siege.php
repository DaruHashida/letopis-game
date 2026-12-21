<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Capital;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\World\World;

/**
 * Кто стоит за стенами, кто под ними и насколько стены и тын прибавляют силы. Правило 21.
 */
final readonly class Siege
{
    public function __construct(
        private Balance $balance,
        private World $world,
    ) {
    }

    /** Держатель, если он сейчас в городе. */
    public function defender(Game $game): ?Band
    {
        $holderId = $this->world->capital()->holderId();
        if (null === $holderId) {
            return null;
        }
        $holder = $game->band($holderId);

        return $this->isDefender($holder) ? $holder : null;
    }

    /** Стоит в городе, а не вышел из него. */
    public function isDefender(Band $band): bool
    {
        return !$band->isEmpty() && !$band->isMoving() && $band->pos()->equals($this->world->capital()->cell());
    }

    public function wallFactor(): float
    {
        return $this->balance->wallDefense + $this->balance->wallStep * $this->world->capital()->walls();
    }

    /**
     * Осаждающие: стоят в клетке по кресту от столицы и заняты осадой.
     *
     * @param list<Band> $bands
     *
     * @return list<Band>
     */
    public function besiegers(array $bands, ?Band $except = null): array
    {
        $capital = $this->world->capital()->cell();

        return array_values(array_filter($bands, static fn (Band $band): bool => $band !== $except && !$band->isEmpty() && !$band->isMoving()
            && 1 === $band->pos()->manh($capital) && Activity::Sieging === $band->activity()));
    }

    /** Тын стоит, если дружина простояла под стенами на этой клетке не меньше шести тиков. */
    public function hasTyn(Band $band, int $tick): bool
    {
        $since = $band->siegeSince();

        return null !== $since && $tick - $since >= $this->balance->tynTicks;
    }

    /** Сила осаждающего против вылазки. */
    public function sortieStrength(Band $band, int $tick): float
    {
        return $band->strength() * ($this->hasTyn($band, $tick) ? $this->balance->tynBonus : 1);
    }
}
