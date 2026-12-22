<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\ReportScene;

/** Рассказывает в донесении о своём роде событий. */
interface EventNarrator
{
    public function tell(ReportScene $scene): void;
}
