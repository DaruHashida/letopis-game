<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Дружины, пути и ходьба — как в прототипе. Хеши сняты dump_bands.py, dump_paths.py и dump_walk.py; полная сверка — `make sverka`.
 */
#[Group('prototype')]
final class SameBandsAsPrototypeTest extends TestCase
{
    /** @return iterable<string, array{callable(int): string, string}> */
    public static function dumps(): iterable
    {
        yield 'дружины на старте' => [BandsDump::ofSeed(...), 'bands'];
        yield 'знание, риск, пути, разведка' => [PathsDump::ofSeed(...), 'paths'];
        yield 'десять суток ходьбы' => [WalkDump::ofSeed(...), 'walk'];
    }

    /** @param callable(int): string $dump */
    #[DataProvider('dumps')]
    #[TestDox('$_dataName')]
    public function testSameAsPrototype(callable $dump, string $name): void
    {
        $lines = file(__DIR__."/$name.sha256", \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertNotEmpty($lines);
        foreach ($lines as $line) {
            [$seed, $hash] = explode(' ', $line);
            self::assertSame($hash, hash('sha256', $dump((int) $seed)), "сид $seed");
        }
    }
}
