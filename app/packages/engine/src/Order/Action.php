<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/** Что делать в шаге наказа. */
enum Action: string
{
    case Hunt = 'промышлять';
    case BigGame = 'крупный зверь';
    case Sell = 'продать';
    case SellAndHire = 'продать, нанять';
    case Hire = 'нанять';
    case Heal = 'лечиться';
    case Ask = 'расспросить';
    case Ambush = 'засада';
    case TollPost = 'застава';
    case Wait = 'ждать';
    case Rest = 'отдых';
    case Take = 'взять';
    case Siege = 'осадить';
    case Hold = 'держать';
    case Explore = 'разведать';
    case Go = 'идти';

    public function hires(): bool
    {
        return self::Hire === $this || self::SellAndHire === $this;
    }

    public function hunts(): bool
    {
        return self::Hunt === $this || self::BigGame === $this;
    }
}
