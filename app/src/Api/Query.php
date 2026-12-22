<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;

/** Числа из строки запроса: нет — значение по умолчанию, не число или вне границ — 422. */
final class Query
{
    public static function int(Request $request, string $name, int $min, int $max, ?int $default = null): ?int
    {
        $raw = $request->query->get($name);
        if (null === $raw || '' === $raw) {
            return $default;
        }
        $value = filter_var($raw, \FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if (false === $value) {
            throw ApiProblem::invalid([['field' => $name, 'message' => "целое число от {$min} до {$max}"]]);
        }

        return $value;
    }
}
