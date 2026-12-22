<?php

declare(strict_types=1);

namespace Poka\Engine\Decision;

/** Какое правило воеводы решило тик: летопись по ним рассказывает, как сработал наказ. */
enum Motive: string
{
    case Trouble = 'беда';
    case SelfHeal = 'лечиться';
    case Nrav = 'нрав';
    case Order = 'наказ';
    case AfterOrder = 'после наказа';
}
