<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Rule;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Decision\PlanFollower;
use Poka\Engine\Engine\TickContext;

/** 4. Шаг наказа. */
final readonly class FollowOrder implements DecisionRule
{
    public function __construct(private PlanFollower $follower)
    {
    }

    public function decide(Band $band, TickContext $ctx): ?Intent
    {
        return $this->follower->decide($band, $ctx);
    }

    public function motive(): Motive
    {
        return Motive::Order;
    }
}
