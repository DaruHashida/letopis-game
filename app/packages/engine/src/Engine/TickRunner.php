<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

/**
 * Прогоняет тик: фазы строго в порядке правила 02.
 */
final readonly class TickRunner
{
    /** @param list<TickPhase> $phases */
    public function __construct(private array $phases)
    {
    }

    /** @return TickContext что было на этом тике */
    public function tick(Game $game): TickContext
    {
        $ctx = new TickContext($game);
        foreach ($this->phases as $phase) {
            $phase->run($ctx);
        }
        $game->clock()->next();

        return $ctx;
    }
}
