<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Gait;
use Poka\Engine\Rules\Movement\MoveTime;
use Poka\Engine\World\Terrain;

/**
 * Куда дружина идёт и сколько тиков осталось.
 */
final readonly class Transit
{
    private function __construct(
        public Cell $to,
        public int $ticksLeft,
    ) {
    }

    public static function step(Cell $to, Terrain $terrain, Gait $gait): self
    {
        return new self($to, MoveTime::into($terrain, $gait));
    }

    /** Отступают всегда обычным ходом. */
    public static function retreat(Cell $to, Terrain $terrain): self
    {
        return new self($to, MoveTime::into($terrain, Gait::Normal));
    }

    public function advance(): self
    {
        return new self($this->to, $this->ticksLeft - 1);
    }

    public function arrived(): bool
    {
        return $this->ticksLeft <= 0;
    }
}
