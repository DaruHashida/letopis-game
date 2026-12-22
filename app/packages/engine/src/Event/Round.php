<?php

declare(strict_types=1);

namespace Poka\Engine\Event;

/**
 * Округление чисел в событиях. Половинки — к чётному, как в прототипе; round() в PHP тянет их от нуля.
 */
final class Round
{
    public static function whole(float $value): int
    {
        return (int) \sprintf('%.0f', $value);
    }

    public static function tenths(float $value): float
    {
        return (float) \sprintf('%.1f', $value);
    }

    public static function hundredths(float $value): float
    {
        return (float) \sprintf('%.2f', $value);
    }
}
