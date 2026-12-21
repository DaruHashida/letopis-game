<?php

declare(strict_types=1);

namespace Poka\Engine\Engine\Phase;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Engine\TickPhase;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\HintSpoken;
use Poka\Engine\World\Village;

/** 2. Летопись оглашает слова стариков торга, пока столицу не нашли. Правило 07. */
final readonly class HintPhase implements TickPhase
{
    public function __construct(
        private Balance $balance,
        private EventLog $events,
    ) {
    }

    public function run(TickContext $ctx): void
    {
        $world = $ctx->game->world();
        $number = array_search($ctx->tick, $this->balance->hintTicks, true);
        if (false === $number || $world->capital()->isFound()) {
            return;
        }
        $capital = $world->capital()->cell();
        $markets = array_values(array_filter($world->villages(), static fn (Village $village): bool => $village->isMarket()));
        usort($markets, static fn (Village $a, Village $b): int => [$a->cell()->manh($capital), $a->cell()->x, $a->cell()->y]
            <=> [$b->cell()->manh($capital), $b->cell()->x, $b->cell()->y]);
        $village = $markets[$number % \count($markets)];
        $this->events->record(new HintSpoken($ctx->tick, $village->cell(), $world->oldTimersWords($village), $number));
        foreach ($ctx->game->bands() as $band) {
            $band->knowledge()->hearWords($village->cell());
        }
    }
}
