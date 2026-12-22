<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Economy;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Hired;
use Poka\Engine\World\Village;
use Poka\Engine\World\World;

/**
 * Наём: в селе — до трёх в сутки на всех, каждый следующий дороже; в столице — держатель, одного в сутки. Правило 10.
 */
final readonly class Hiring
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Newcomers $newcomers,
        private EventLog $events,
    ) {
    }

    /** Второго за день в селе переманивают вдвое дороже, третьего — втрое. */
    public function price(Village $village): float
    {
        return $this->balance->hireCost * (1 + $village->hiredToday());
    }

    /** Сколько свободного серебра нужно, чтобы нанимать здесь дальше. */
    public function silverNeeded(Band $band): float
    {
        $village = $this->world->villageAt($band->pos());

        return (null === $village ? $this->balance->hireCost : $this->price($village)) + $this->balance->hireReserve;
    }

    /**
     * Цена — на этот тик: если в селе только что наняла другая дружина, человек уже дороже.
     * Тогда условие «свободного ≥ цена + 10» проверяют заново, и не хватает — не нанимают: в долг людей не берут.
     */
    public function hire(Band $band, int $tick): void
    {
        $village = $this->world->villageAt($band->pos());
        $cost = null === $village ? $this->balance->hireCost : $this->price($village);
        if ($band->freeSilver($this->balance) < $cost + $this->balance->hireReserve) {
            return;
        }
        $band->plan()?->countHire();
        $band->changeSilver(-$cost);
        $person = $this->newcomers->next();
        $band->addPerson($person);
        if (null === $village) {
            $this->world->capital()->recordHire();
        } else {
            $village->recordHire();
        }
        $this->events->record(new Hired($tick, $band->id(), $person->name(), $band->pos(), $cost, $person->trait()));
    }
}
