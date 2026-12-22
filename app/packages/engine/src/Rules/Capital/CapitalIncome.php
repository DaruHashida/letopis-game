<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Capital;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\GlorySource;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Intercepted;
use Poka\Engine\World\World;

/**
 * Слава и дань столицы за тик: держателю две доли, осаждающему две, посту на дороге одна. Правило 20.
 */
final readonly class CapitalIncome
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private EventLog $events,
    ) {
    }

    /**
     * @param list<Band> $besiegers осаждают, если город в осаде
     * @param list<Band> $posts     посты на дорогах
     */
    public function share(Band $holder, array $besiegers, array $posts, TickContext $ctx): void
    {
        $capital = $this->world->capital();
        $m = $ctx->dayMultiplier();
        $weight = $this->balance->holderShare + $this->balance->siegeShare * \count($besiegers) + $this->balance->roadShare * \count($posts);
        // В блокаде город в голоде, держателю не до славы.
        if (!$capital->isBlockaded()) {
            $holder->glory()->accrue(GlorySource::Capital, $m * $this->balance->holderShare / $weight);
        }
        foreach ($besiegers as $band) {
            $band->glory()->accrue(GlorySource::Siege, $m * $this->balance->siegeShare / $weight);
        }
        foreach ($posts as $band) {
            $band->glory()->accrue(GlorySource::Tribute, $m * $this->balance->roadShare / $weight);
        }

        $taxWeight = $this->balance->holderShare + $this->balance->roadTaxShare * \count($posts);
        foreach ($posts as $band) {
            if (!$capital->isBesieged()) {
                $band->changeSilver($this->balance->capitalTax * ($capital->isBlockaded() ? 1 / \count($posts) : $this->balance->roadTaxShare / $taxWeight));
            }
            if (0 === $ctx->tick % $this->balance->interceptEvery) {
                $this->events->record(new Intercepted($ctx->tick, $band->id(), $holder->id(), $band->pos()));
            }
        }
        if (!$capital->isStarving()) {
            $cut = $this->balance->roadTaxShare * \count($posts) / $taxWeight;
            $holder->changeSilver($this->balance->capitalTax * (1 - $cut));
        }
    }
}
