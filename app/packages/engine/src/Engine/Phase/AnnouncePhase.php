<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Announced;

/** 3. Летопись объявляет находку столицы: теперь её знают все. */
final readonly class AnnouncePhase implements TickPhase
{
    public function __construct(private EventLog $events)
    {
    }

    public function run(TickContext $ctx): void
    {
        $capital = $ctx->game->world()->capital();
        $at = $capital->announceAt();
        if (null === $at || $ctx->tick < $at) {
            return;
        }
        foreach ($ctx->game->bands() as $band) {
            $band->knowledge()->hearOfCapital($capital->cell());
        }
        $this->events->record(new Announced($ctx->tick, $capital->foundBy() ?? throw new \LogicException('Объявляют ненайденную столицу.')));
        $capital->announced();
    }
}
