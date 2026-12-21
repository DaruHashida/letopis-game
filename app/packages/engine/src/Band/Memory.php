<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

/**
 * Что дружина помнит о чужих. Сколько помнить — решают правила.
 */
final class Memory
{
    /** @var array<int, int> id дружины → тик, когда она нас побила */
    private array $beatenBy = [];

    /** @var array<int, int> id дружины → тик, когда она нам заплатила */
    private array $paidBy = [];

    private ?Grudge $grudge = null;

    /** @var array<int, int> id дружины → тик, когда последний раз её видели рядом */
    private array $lastSeen = [];

    public function beatenBy(int $bandId): ?int
    {
        return $this->beatenBy[$bandId] ?? null;
    }

    public function paidBy(int $bandId): ?int
    {
        return $this->paidBy[$bandId] ?? null;
    }

    public function grudge(): ?Grudge
    {
        return $this->grudge;
    }

    public function rememberDefeat(int $bandId, int $tick): void
    {
        $this->beatenBy[$bandId] = $tick;
    }

    public function rememberPayment(int $bandId, int $tick): void
    {
        $this->paidBy[$bandId] = $tick;
    }

    /** Видит чужого сейчас; true — если давно не видели и встречу стоит записать. */
    public function see(int $bandId, int $tick, int $gap): bool
    {
        $isNew = $tick - ($this->lastSeen[$bandId] ?? -999) > $gap;
        $this->lastSeen[$bandId] = $tick;

        return $isNew;
    }

    public function holdGrudge(Grudge $grudge): void
    {
        $this->grudge = $grudge;
    }
}
