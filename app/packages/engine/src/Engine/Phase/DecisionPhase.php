<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Decision\Voevoda;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;

/** 6. Решения: каждая непустая дружина не в пути, по порядку id. */
final readonly class DecisionPhase implements TickPhase
{
    public function __construct(private Voevoda $voevoda)
    {
    }

    public function run(TickContext $ctx): void
    {
        foreach ($ctx->game->bands() as $band) {
            if (!$band->isEmpty() && !$band->isMoving()) {
                $ctx->decide($band->id(), $this->voevoda->decide($band, $ctx));
            }
        }
    }
}
