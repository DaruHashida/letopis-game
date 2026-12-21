<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Intent;

/** Требовать плату: мзду по нраву «лихо» или пошлину на заставе. */
final readonly class DemandIntent implements Intent
{
    public function __construct(
        public int $targetId,
        public TollKind $kind,
    ) {
    }
}
