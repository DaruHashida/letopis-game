<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

/**
 * Забытая столица: где стоит, кто нашёл и когда об этом узнают все.
 */
final class Capital
{
    private ?int $foundBy = null;
    private ?int $foundAt = null;
    private ?int $announceAt = null;
    private ?int $holderId = null;

    public function __construct(private readonly Cell $cell)
    {
    }

    public function cell(): Cell
    {
        return $this->cell;
    }

    /** Первая вошедшая дружина находит столицу и становится держателем. */
    public function discover(int $bandId, int $tick, int $announceAt): void
    {
        if ($this->isFound()) {
            throw new \LogicException('Столицу уже нашли.');
        }

        $this->foundBy = $bandId;
        $this->foundAt = $tick;
        $this->announceAt = $announceAt;
        $this->holderId = $bandId;
    }

    public function release(): void
    {
        $this->holderId = null;
    }

    public function isFound(): bool
    {
        return null !== $this->foundBy;
    }

    public function foundBy(): ?int
    {
        return $this->foundBy;
    }

    public function foundAt(): ?int
    {
        return $this->foundAt;
    }

    public function announceAt(): ?int
    {
        return $this->announceAt;
    }

    public function holderId(): ?int
    {
        return $this->holderId;
    }
}
