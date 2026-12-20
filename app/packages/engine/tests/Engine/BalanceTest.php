<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Engine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Engine\Balance;

final class BalanceTest extends TestCase
{
    public function testWithChangesOnlyNamedNumbers(): void
    {
        $default = new Balance();
        $changed = $default->with(['mapSize' => 5, 'roadGap' => 0.5]);

        self::assertSame(5, $changed->mapSize);
        self::assertSame(0.5, $changed->roadGap);
        self::assertSame($default->villageCount, $changed->villageCount);
        self::assertSame(26, $default->mapSize);
    }

    /** @return iterable<string, array{int, int, int, int, int}> */
    public static function companies(): iterable
    {
        yield 'один человек' => [1, 8, 26, 12, 4];
        yield 'восемь' => [8, 8, 26, 12, 4];
        yield 'девять' => [9, 9, 28, 13, 4];
        yield 'двенадцать' => [12, 12, 32, 18, 6];
        yield 'шестнадцать' => [16, 16, 37, 24, 8];
    }

    #[DataProvider('companies')]
    public function testMapGrowsWithPlayers(int $players, int $bands, int $size, int $villages, int $markets): void
    {
        $balance = Balance::forPlayers($players);

        self::assertSame(
            [$bands, $size, $villages, $markets],
            [$balance->bandCount, $balance->mapSize, $balance->villageCount, $balance->marketCount],
        );
    }

    public function testSmallCompanyPlaysByDefaultRules(): void
    {
        self::assertEquals(new Balance(), Balance::forPlayers(3));
    }

    /** @return iterable<array{int}> */
    public static function wrongCompanies(): iterable
    {
        yield [0];
        yield [17];
    }

    #[DataProvider('wrongCompanies')]
    public function testCompanySizeIsLimited(int $players): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Balance::forPlayers($players);
    }

    public function testUnknownNumberIsRejected(): void
    {
        $this->expectException(\Error::class);
        (new Balance())->with(['такого' => 1]);
    }
}
