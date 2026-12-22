<?php

declare(strict_types=1);

namespace Poka\Engine\Event\Type;

use Poka\Engine\Decision\Intent\TollKind;
use Poka\Engine\Event\EventType;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Round;

final readonly class TollPaid implements GameEvent
{
    public function __construct(
        private int $tick,
        public int $payerId,
        public int $collectorId,
        public TollKind $kind,
        public float $furs,
        public float $silver,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): EventType
    {
        return EventType::TollPaid;
    }

    public function payload(): array
    {
        return [
            'frm' => $this->payerId,
            'to' => $this->collectorId,
            'kind' => $this->kind->value,
            'furs' => Round::whole($this->furs),
            'silver' => Round::whole($this->silver),
        ];
    }
}
