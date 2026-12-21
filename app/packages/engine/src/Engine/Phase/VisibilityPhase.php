<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Met;
use Poka\Engine\Rules\Knowledge\Visibility;

/** 5. Кто кого видит; летописи — о встрече, не чаще раза в 12 тиков на пару. */
final readonly class VisibilityPhase implements TickPhase
{
    public function __construct(
        private Balance $balance,
        private Visibility $visibility,
        private EventLog $events,
    ) {
    }

    public function run(TickContext $ctx): void
    {
        $visible = $this->visibility->look($ctx->game->bands(), $ctx->arrivedIds());
        $ctx->setVisible($visible);
        foreach ($ctx->game->bands() as $band) {
            foreach ($ctx->visibleTo($band) as $other) {
                if ($band->memory()->see($other->id(), $ctx->tick, $this->balance->meetGap)) {
                    $this->events->record(new Met($ctx->tick, $band->id(), $other->id(), $band->pos(), $other->size(), $other->strength() > $band->strength()));
                }
            }
        }
    }
}
