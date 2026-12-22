<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Rule;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Engine\TickContext;

/** Одно правило из таблицы правила 05: null — не сработало, решает следующее. */
interface DecisionRule
{
    public function decide(Band $band, TickContext $ctx): ?Intent;

    public function motive(): Motive;
}
