<?php

declare(strict_types=1);

namespace App\Recruitment;

/** Имя князя, что пишет игрок: от 2 до 20 русских букв (ФТ-02). */
final class PrinceName
{
    /** @return string|null имя с большой буквы; null — так князя не назвать */
    public static function parse(string $text): ?string
    {
        $name = trim($text);
        if (1 !== preg_match('/^[а-яё]{2,20}$/iu', $name)) {
            return null;
        }

        return mb_convert_case($name, \MB_CASE_TITLE);
    }
}
