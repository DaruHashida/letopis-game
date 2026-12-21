<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Intent;

use Poka\Engine\Band\Activity;

/** Остаться на месте и делать своё: промысел, торг, лечение, засада… */
final readonly class StayIntent implements Intent
{
    public function __construct(
        public Activity $activity,
        public bool $hide = false,
    ) {
    }
}
