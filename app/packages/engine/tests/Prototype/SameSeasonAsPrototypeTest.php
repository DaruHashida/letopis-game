<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Весь сезон с ботами на сидах, где вместе случается каждое событие правил.
 * Без группы prototype: сезон считается за четверть секунды, и мутационные тесты проверяют им тик целиком.
 */
final class SameSeasonAsPrototypeTest extends TestCase
{
    #[TestDox('Четырнадцать суток по наказам ботов прототипа — тот же журнал, что у прототипа')]
    public function testSameSeasonAsPrototype(): void
    {
        self::assertSameDumps('season.sha256', SeasonDump::ofSeed(...));
    }

    #[TestDox('Боты движка отдают те же наказы, что боты прототипа, и сезон идёт так же')]
    public function testSameBotsAsPrototype(): void
    {
        self::assertSameDumps('boty.sha256', SeasonDump::withBots(...));
    }

    /** @param \Closure(int): string $dump */
    private static function assertSameDumps(string $hashes, \Closure $dump): void
    {
        $lines = file(__DIR__.'/'.$hashes, \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertNotEmpty($lines);
        foreach ($lines as $line) {
            [$seed, $hash] = explode(' ', $line);
            self::assertSame($hash, hash('sha256', $dump((int) $seed)), "сид $seed");
        }
    }
}
