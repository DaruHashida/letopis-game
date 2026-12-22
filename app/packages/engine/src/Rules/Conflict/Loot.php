<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Conflict;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;

/**
 * Отдать часть мехов и серебра: добыча победителя, мзда, пошлина.
 */
final readonly class Loot
{
    public function __construct(private Balance $balance)
    {
    }

    /**
     * @param float $minSilver столько серебра берут, даже если доля меньше, — но не больше, чем есть
     *
     * @return array{float, float} сколько отдали мехов и серебра
     */
    public function take(Band $from, Band $to, float $fursShare, float $silverShare, float $minSilver = 0.0): array
    {
        $furs = $from->furs() * $fursShare;
        $silver = max(min($minSilver, $from->silver()), $from->silver() * $silverShare);
        $from->changeFurs(-$furs);
        $from->changeSilver(-$silver);
        // Что не влезло в мешки победителя, пропадает.
        $to->stowFurs($furs, $to->capacity($this->balance));
        $to->changeSilver($silver);

        return [$furs, $silver];
    }
}
