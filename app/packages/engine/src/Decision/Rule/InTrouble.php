<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Rule;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Intent\StayIntent;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Engine\TickContext;

/** 1. После засеки — стоять, пока не выберутся. */
final readonly class InTrouble implements DecisionRule
{
    public function decide(Band $band, TickContext $ctx): ?Intent
    {
        return ($band->stuckUntil() ?? 0) > $ctx->tick ? new StayIntent(Activity::Stuck) : null;
    }

    public function motive(): Motive
    {
        return Motive::Trouble;
    }
}
