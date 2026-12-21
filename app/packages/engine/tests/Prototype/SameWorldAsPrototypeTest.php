<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Тот же сид даёт ту же карту, что Python-прототип. Эталоны сняты dump_world.py; полная сверка — `make sverka`.
 */
final class SameWorldAsPrototypeTest extends TestCase
{
    #[TestDox('Сид 46: рельеф, деревни, трассы и гиблые места — клетка в клетку')]
    public function testWholeWorld(): void
    {
        self::assertStringEqualsFile(__DIR__.'/world-46.txt', WorldDump::ofSeed(46));
    }

    #[TestDox('Двести сидов: дампы совпадают по хешу')]
    public function testManyWorlds(): void
    {
        $lines = file(__DIR__.'/worlds-0-199.sha256', \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertCount(200, $lines);
        foreach ($lines as $line) {
            [$seed, $hash] = explode(' ', $line);
            self::assertSame($hash, hash('sha256', WorldDump::ofSeed((int) $seed)), "сид $seed");
        }
    }
}
