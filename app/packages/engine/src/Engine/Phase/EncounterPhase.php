<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Rules\Conflict\Encounters;

/** 7. Встречи: нападения и требования платы. */
final readonly class EncounterPhase implements TickPhase
{
    public function __construct(private Encounters $encounters)
    {
    }

    public function run(TickContext $ctx): void
    {
        $this->encounters->resolve($ctx);
    }
}
