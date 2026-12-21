<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

final class Person
{
    private const FULL_HEALTH = 100.0;

    private float $health = self::FULL_HEALTH;

    public function __construct(
        private readonly string $name,
        private readonly string $trait,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function trait(): string
    {
        return $this->trait;
    }

    public function health(): float
    {
        return $this->health;
    }

    public function isDead(): bool
    {
        return $this->health <= 0;
    }

    public function hurt(float $damage): void
    {
        $this->health -= $damage;
    }

    public function heal(float $amount): void
    {
        $this->health = min(self::FULL_HEALTH, $this->health + $amount);
    }
}
