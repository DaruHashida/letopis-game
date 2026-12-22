<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\Rules\Life\Respawn;
use Poka\Engine\Rules\Life\Upkeep;

/**
 * 1. Вечер, 21:00: жалованье, возрождение, новый торговый день, наказы в силу.
 * На тике 0 — только наказы: сезон начинается вечером.
 */
final readonly class EveningPhase implements TickPhase
{
    public function __construct(
        private Balance $balance,
        private Upkeep $upkeep,
        private Respawn $respawn,
    ) {
    }

    public function run(TickContext $ctx): void
    {
        if (0 !== $ctx->tick % $this->balance->ticksPerDay) {
            return;
        }
        $game = $ctx->game;
        if ($ctx->tick > 0) {
            foreach ($game->bands() as $band) {
                $this->upkeep->collect($band, $ctx->tick);
            }
            foreach ($game->bands() as $band) {
                $this->respawn->apply($band, $ctx->tick);
            }
            foreach ($game->world()->villages() as $village) {
                $village->closeDay();
            }
            $game->world()->capital()->closeDay();
        }
        foreach ($game->bands() as $band) {
            if ($band->isOut()) {
                continue;
            }
            // Не отдали нового наказа — вчерашний начинается заново; у игрока, что не отдал ни одного, — первый наказ.
            $order = $game->botOrder($band) ?? $game->takeOrder($band->id()) ?? $band->plan()->order ?? $game->firstOrder($band);
            if (null !== $order) {
                $band->follow(new PlanCursor($order, $ctx->tick));
            }
        }
    }
}
