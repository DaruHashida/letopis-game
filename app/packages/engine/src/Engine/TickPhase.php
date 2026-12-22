<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

interface TickPhase
{
    public function run(TickContext $ctx): void;
}
