<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Geometry\Cell;

/**
 * Слова летописи: заглавные буквы, числа с существительными, часы пути, стороны.
 */
final class Words
{
    public static function cap(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    public static function decap(string $text): string
    {
        return mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    /** Форма слова при числе: один мех, два меха, пять мехов. */
    public static function plural(int $n, string $one, string $few, string $many): string
    {
        $n = abs($n);
        if (1 === $n % 10 && 11 !== $n % 100) {
            return $one;
        }
        if (\in_array($n % 10, [2, 3, 4], true) && !\in_array($n % 100, [12, 13, 14], true)) {
            return $few;
        }

        return $many;
    }

    public static function furs(int|float $n): string
    {
        $n = (int) $n;

        return $n.' '.self::plural($n, 'мех', 'меха', 'мехов');
    }

    /** Сколько идти, словами: «около часа», «три часа», «полдня». Тик — десять минут. */
    public static function hours(int|float $ticks): string
    {
        $h = max(1, self::round($ticks / 6));
        if ($h <= 1) {
            return 'около часа';
        }
        if ($h > 20) {
            return $h < 32 ? 'около суток' : ($h < 44 ? 'полтора суток' : 'двое суток и больше');
        }
        if ($h >= 11 && $h <= 13) {
            return 'полдня';
        }

        return PhraseBook::NUM[$h].' '.self::plural($h, 'час', 'часа', 'часов');
    }

    /** «В трёх часах пути». */
    public static function hoursAway(int|float $ticks): string
    {
        $h = max(1, self::round($ticks / 6));
        $at = [1 => 'в часе', 2 => 'в двух часах', 3 => 'в трёх часах', 4 => 'в четырёх часах', 5 => 'в пяти часах',
            6 => 'в шести часах', 7 => 'в семи часах', 8 => 'в восьми часах', 9 => 'в девяти часах', 10 => 'в десяти часах'];

        return ($at[$h] ?? ($h <= 14 ? 'в полудне' : 'в дне')).' пути';
    }

    /** @param iterable<string> $names */
    public static function join(iterable $names): string
    {
        $names = [...$names];
        $last = array_pop($names);
        if (null === $last) {
            return '';
        }

        return [] === $names ? $last : implode(', ', $names).' и '.$last;
    }

    public static function fallen(int $n): string
    {
        return [0 => '', 1 => ' Погиб один человек.', 2 => ' Погибли двое.', 3 => ' Погибли трое.', 4 => ' Погибли четверо.'][$n]
            ?? ' Полегло много людей.';
    }

    /** В какой стороне $to от $from: N, NE, … — или null, если это та же клетка или почти прямо. */
    public static function side(Cell $from, Cell $to): ?string
    {
        $dx = $to->x - $from->x;
        $dy = $to->y - $from->y;
        if (0 === $dx && 0 === $dy) {
            return null;
        }
        $ns = $dy < 0 ? 'N' : ($dy > 0 ? 'S' : '');
        $ew = $dx > 0 ? 'E' : ($dx < 0 ? 'W' : '');
        if (abs($dx) > 2 * abs($dy)) {
            $ns = '';
        }
        if (abs($dy) > 2 * abs($dx)) {
            $ew = '';
        }

        return '' === $ns.$ew ? null : $ns.$ew;
    }

    public static function timeMarker(int $hour): string
    {
        return match (true) {
            $hour >= 21 || $hour < 5 => 'ночью',
            $hour < 8 => 'на рассвете',
            $hour < 11 => 'утром',
            $hour < 14 => 'к полудню',
            $hour < 17 => 'после полудня',
            default => 'к вечеру',
        };
    }

    /** Чем заняты — голосом воеводы: «разведывает на юг» → «разведываем на юг». */
    public static function doing(string $label): string
    {
        foreach (PhraseBook::DOING as [$activity, $words]) {
            if (str_starts_with($label, $activity)) {
                return $words.substr($label, \strlen($activity));
            }
        }

        return $label;
    }

    /** Округление до ближайшего чётного на половине — так округляет прототип. */
    public static function round(int|float $x): int
    {
        return (int) round($x, 0, \PHP_ROUND_HALF_EVEN);
    }
}
