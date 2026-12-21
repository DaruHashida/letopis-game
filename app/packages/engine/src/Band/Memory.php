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

    public function holdGrudge(Grudge $grudge): void
    {
        $this->grudge = $grudge;
    }
}
