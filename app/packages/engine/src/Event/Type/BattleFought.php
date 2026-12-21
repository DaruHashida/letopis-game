<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Decision\Intent\AttackMode;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Round;
use Poka\Engine\Geometry\Cell;

final readonly class BattleFought implements GameEvent
{
    /**
     * @param array<int, list<string>> $fallen id дружины → имена погибших
     * @param int                      $glory  отнятая слава
     */
    public function __construct(
        private int $tick,
        public int $attackerId,
        public int $defenderId,
        public int $winnerId,
        public Cell $cell,
        public float $chance,
        public AttackMode $mode,
        public array $fallen,
        public int $glory,
        public int $attackers,
        public int $defenders,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::BattleFought;
    }

    public function payload(): array
    {
        return [
            'att' => $this->attackerId,
            'dfn' => $this->defenderId,
            'win' => $this->winnerId,
            'cell' => self::cell($this->cell),
            'p' => Round::hundredths($this->chance),
            'mode' => $this->mode->value,
            'helpers' => [],
            'fallen' => $this->fallen,
            'glory' => $this->glory,
            'n_att' => $this->attackers,
            'n_dfn' => $this->defenders,
        ];
    }

    /** @return array{int, int} */
    private static function cell(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
