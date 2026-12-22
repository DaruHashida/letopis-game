<?php

declare(strict_types=1);

namespace App\Season;

/** Довести сезон до тика, который ему положен по часам. */
final readonly class AdvanceGame
{
    public function __construct(public int $seasonId)
    {
    }
}
