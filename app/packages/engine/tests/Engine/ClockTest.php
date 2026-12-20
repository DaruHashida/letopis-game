<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Engine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Clock;

final class ClockTest extends TestCase
{
    /** @return iterable<string, array{int, int, int, int}> */
    public static function moments(): iterable
    {
        yield 'начало сезона' => [0, 1, 21, 0];
        yield 'перед полуночью' => [17, 1, 23, 50];
        yield 'полночь' => [18, 2, 0, 0];
        yield 'первое утро' => [66, 2, 8, 0];
        yield 'первые слова стариков' => [498, 5, 8, 0];
        yield 'вторые слова стариков' => [930, 8, 8, 0];
        yield 'последний тик' => [2015, 15, 20, 50];
    }

    #[DataProvider('moments')]
    public function testDayAndTime(int $tick, int $day, int $hour, int $minute): void
    {
        $clock = self::at($tick);

        self::assertSame([$day, $hour, $minute], [$clock->day(), $clock->hour(), $clock->minuteOfDay() % 60]);
    }

    /** @return iterable<string, array{int, int}> */
    public static function tickOfDayMoments(): iterable
    {
        yield 'вечер' => [144, 0];
        yield 'утро второго дня' => [144 + 66, 66];
        yield 'перед вечером' => [287, 143];
    }

    #[DataProvider('tickOfDayMoments')]
    public function testTickOfDay(int $tick, int $expected): void
    {
        self::assertSame($expected, self::at($tick)->tickOfDay());
    }

    /** @return iterable<int, array{int, float}> */
    public static function multipliers(): iterable
    {
        foreach ([1 => 1.0, 2 => 1.25, 3 => 1.5, 5 => 2.0, 7 => 2.5, 9 => 3.0, 11 => 3.5, 13 => 4.0, 14 => 4.25, 15 => 4.5] as $day => $m) {
            yield $day => [$day, $m];
        }
    }

    #[DataProvider('multipliers')]
    public function testDayMultiplier(int $day, float $expected): void
    {
        $midnight = max(0, 18 + 144 * ($day - 2));

        self::assertSame($day, self::at($midnight)->day());
        self::assertSame($expected, self::at($midnight)->dayMultiplier());
    }

    /** @return iterable<string, array{int, int}> */
    public static function discoveries(): iterable
    {
        yield 'в 8:40 — объявят в 14:00' => [70, 102];
        yield 'в 20:20 — объявят в 8:00 завтра' => [140, 210];
        yield 'ровно в 8:00 — уже в 14:00' => [66, 102];
        yield 'ровно в 20:00 — в 8:00 завтра' => [138, 210];
        yield 'в 19:50 — через тик' => [137, 138];
        yield 'после полуночи — в 8:00' => [18, 66];
        yield 'в первый вечер' => [0, 66];
    }

    #[DataProvider('discoveries')]
    public function testAnnounceTick(int $found, int $announced): void
    {
        self::assertSame($announced, self::at($found)->announceTick());
    }

    public function testSeasonLastsFourteenDays(): void
    {
        self::assertSame(2016, (new Balance())->seasonTicks());
        $clock = self::at(2015);
        self::assertFalse($clock->isSeasonOver());

        $clock->next();

        self::assertSame(2016, $clock->tick());
        self::assertTrue($clock->isSeasonOver());
    }

    private static function at(int $tick): Clock
    {
        return new Clock(new Balance(), $tick);
    }
}
