<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Rules\Movement\Arrivals;

/** 4. Движение. Кто сидел в засаде к началу тика, запоминается до хода. */
final readonly class MovementPhase implements TickPhase
{
    public function __construct(private Arrivals $arrivals)
    {
    }

    public function run(TickContext $ctx): void
    {
        foreach ($ctx->game->bands() as $band) {
            if ($band->isHidden()) {
                $ctx->rememberHidden($band->id());
            }
        }
        $ctx->setArrived($this->arrivals->advance($ctx->game->bands(), $ctx->tick));
    }
}
