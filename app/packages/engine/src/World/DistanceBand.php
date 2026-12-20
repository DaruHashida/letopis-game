<?php

declare(strict_types=1);

namespace Poka\Engine\World;

/**
 * Даль до столицы словами стариков.
 */
enum DistanceBand: string
{
    case UnderDay = 'меньше дня';
    case AboutDay = 'около дня';
    case DayAndHalf = 'полтора дня';
    case TwoDaysOrMore = 'два дня и больше';

    /** @param int $steps шагов по кресту */
    public static function fromSteps(int $steps): self
    {
        return match (true) {
            $steps <= 5 => self::UnderDay,
            $steps <= 9 => self::AboutDay,
            $steps <= 13 => self::DayAndHalf,
            default => self::TwoDaysOrMore,
        };
    }
}
