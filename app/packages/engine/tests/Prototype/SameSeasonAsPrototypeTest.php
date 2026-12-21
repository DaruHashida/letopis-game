<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Весь сезон по наказам ботов прототипа на сидах, где случается каждое событие правил.
 * Без группы prototype: сезон считается за четверть секунды, и мутационные тесты проверяют им тик целиком.
 */
final class SameSeasonAsPrototypeTest extends TestCase
{
    #[TestDox('Четырнадцать суток по наказам ботов — тот же журнал, что у прототипа')]
    public function testSameSeasonAsPrototype(): void
    {
        $lines = file(__DIR__.'/season.sha256', \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertNotEmpty($lines);
        foreach ($lines as $line) {
            [$seed, $hash] = explode(' ', $line);
            self::assertSame($hash, hash('sha256', SeasonDump::ofSeed((int) $seed)), "сид $seed");
        }
    }
}
