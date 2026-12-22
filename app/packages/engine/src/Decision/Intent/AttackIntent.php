<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Intent;

final readonly class AttackIntent implements Intent
{
    public function __construct(
        public int $targetId,
        public AttackMode $mode,
    ) {
    }
}
