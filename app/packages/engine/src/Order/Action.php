<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/** Что делать в шаге наказа. */
enum Action: string
{
    case Hunt = 'промышлять';
    case Sell = 'продать';
    case SellAndHire = 'продать, нанять';
    case Ask = 'расспросить';
    case Ambush = 'засада';
    case TollPost = 'застава';
    case Take = 'взять';
    case Siege = 'осадить';
    case Hold = 'держать';
    case Explore = 'разведать';
    case Go = 'идти';
}
