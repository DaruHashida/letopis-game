<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

/**
 * JSON, каким его пишет json.dumps(..., ensure_ascii=False, sort_keys=True, separators=(',', ':')) в прототипе.
 * Словарь с целыми ключами передают как \ArrayObject: иначе он неотличим от списка.
 */
final class PythonJson
{
    public static function encode(mixed $value): string
    {
        return match (true) {
            null === $value => 'null',
            \is_bool($value) => $value ? 'true' : 'false',
            \is_int($value) => (string) $value,
            \is_float($value) => self::float($value),
            \is_string($value) => json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            $value instanceof \ArrayObject => self::object($value->getArrayCopy()),
            \is_array($value) && array_is_list($value) => '['.implode(',', array_map(self::encode(...), $value)).']',
            \is_array($value) => self::object($value),
            default => throw new \InvalidArgumentException('Такого в событиях не бывает: '.get_debug_type($value)),
        };
    }

    /** @param array<array-key, mixed> $items */
    private static function object(array $items): string
    {
        ksort($items, \SORT_STRING);
        $pairs = [];
        foreach ($items as $key => $item) {
            $pairs[] = self::encode((string) $key).':'.self::encode($item);
        }

        return '{'.implode(',', $pairs).'}';
    }

    /** repr() из Python: 2.0, 0.1, 1e+16, 1e-05. */
    private static function float(float $value): string
    {
        $text = json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
        if (!str_contains($text, 'e')) {
            return $text;
        }
        [$mantissa, $exponent] = explode('e', $text);

        return preg_replace('/\.0$/', '', $mantissa).'e'.$exponent[0].str_pad(substr($exponent, 1), 2, '0', \STR_PAD_LEFT);
    }
}
