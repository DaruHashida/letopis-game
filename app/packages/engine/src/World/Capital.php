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
    private int $walls = 0;
    private int $siegeTicks = 0;
    private bool $besieged = false;
    private bool $blockade = false;
    private int $hiredToday = 0;

    /** @var list<int> id дружин, что стоят постами на дорогах у города */
    private array $roadPosts = [];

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

    public function seize(int $bandId): void
    {
        $this->holderId = $bandId;
    }

    /** Летопись объявила находку. */
    public function announced(): void
    {
        $this->announceAt = null;
    }

    public function walls(): int
    {
        return $this->walls;
    }

    public function raiseWalls(int $max): void
    {
        $this->walls = min($max, $this->walls + 1);
    }

    public function lowerWalls(): void
    {
        $this->walls = max(0, $this->walls - 1);
    }

    public function isBesieged(): bool
    {
        return $this->besieged;
    }

    public function isBlockaded(): bool
    {
        return $this->blockade;
    }

    /** Голод в городе — от осады или от блокады, один раз. */
    public function isStarving(): bool
    {
        return $this->besieged || $this->blockade;
    }

    /** @param list<int> $roadPosts */
    public function setSiege(bool $besieged, bool $blockade, array $roadPosts): void
    {
        $this->besieged = $besieged;
        $this->blockade = $blockade;
        $this->roadPosts = $roadPosts;
    }

    /** @return list<int> */
    public function roadPosts(): array
    {
        return $this->roadPosts;
    }

    /** @return int сколько тиков осада стоит без перерыва */
    public function continueSiege(): int
    {
        return ++$this->siegeTicks;
    }

    public function liftSiege(): void
    {
        $this->siegeTicks = 0;
    }

    public function hiredToday(): int
    {
        return $this->hiredToday;
    }

    public function recordHire(): void
    {
        ++$this->hiredToday;
    }

    public function closeDay(): void
    {
        $this->hiredToday = 0;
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
