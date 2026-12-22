<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Motive;

/**
 * Что живёт один тик: кто вошёл в клетку, кто сидел в засаде, кто кого видит, решения и кто уже бился.
 */
final class TickContext
{
    public readonly int $tick;

    /** @var list<int> */
    private array $arrived = [];

    /** @var array<int, true> */
    private array $wasHidden = [];

    /** @var array<int, list<int>> */
    private array $visible = [];

    /** @var array<int, Intent> по id, в порядке решений */
    private array $intents = [];

    /** @var array<int, Motive> по id */
    private array $motives = [];

    /** @var array<int, true> */
    private array $engaged = [];

    public function __construct(public readonly Game $game)
    {
        $this->tick = $game->clock()->tick();
    }

    /** @param list<int> $ids */
    public function setArrived(array $ids): void
    {
        $this->arrived = $ids;
    }

    public function arrived(int $bandId): bool
    {
        return \in_array($bandId, $this->arrived, true);
    }

    /** @return list<int> */
    public function arrivedIds(): array
    {
        return $this->arrived;
    }

    public function rememberHidden(int $bandId): void
    {
        $this->wasHidden[$bandId] = true;
    }

    /** Сидела в засаде к началу тика. */
    public function wasHidden(int $bandId): bool
    {
        return isset($this->wasHidden[$bandId]);
    }

    /** @param array<int, list<int>> $visible */
    public function setVisible(array $visible): void
    {
        $this->visible = $visible;
    }

    /** @return list<Band> чужие, которых дружина видит, по id */
    public function visibleTo(Band $band): array
    {
        return array_map($this->game->band(...), $this->visible[$band->id()] ?? []);
    }

    public function decide(int $bandId, Intent $intent, Motive $motive): void
    {
        $this->intents[$bandId] = $intent;
        $this->motives[$bandId] = $motive;
    }

    /** Какое правило воеводы решило этот тик; null — дружина не решала: в пути или пуста. */
    public function motiveOf(int $bandId): ?Motive
    {
        return $this->motives[$bandId] ?? null;
    }

    public function intentOf(int $bandId): ?Intent
    {
        return $this->intents[$bandId] ?? null;
    }

    /** @return array<int, Intent> */
    public function intents(): array
    {
        return $this->intents;
    }

    public function engage(int ...$bandIds): void
    {
        foreach ($bandIds as $id) {
            $this->engaged[$id] = true;
        }
    }

    public function isEngaged(int $bandId): bool
    {
        return isset($this->engaged[$bandId]);
    }

    public function dayMultiplier(): float
    {
        return $this->game->clock()->dayMultiplier();
    }
}
