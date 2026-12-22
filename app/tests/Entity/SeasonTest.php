<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Season;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class SeasonTest extends TestCase
{
    private const START = '2027-01-05 21:00:00';

    #[TestDox('Живая скорость: тик раз в 10 минут, окно наказа идёт как всё')]
    public function testLiveSpeed(): void
    {
        $season = self::season(600);

        self::assertSame(0, $season->dueTick(self::at(599)));
        self::assertSame(1, $season->dueTick(self::at(600)));
        self::assertSame(140, $season->dueTick(self::at(140 * 600)));
        self::assertSame(144, $season->dueTick(self::at(86400)));
    }

    #[TestDox('Демо-скорость: до 20:00 тик в секунду, с 20:00 до 21:00 — по 20 секунд, окно две минуты')]
    public function testDemoOrderWindow(): void
    {
        $season = self::season(1);

        self::assertSame(137, $season->dueTick(self::at(137)));
        self::assertSame(138, $season->dueTick(self::at(138)));
        self::assertSame(138, $season->dueTick(self::at(157)));
        self::assertSame(139, $season->dueTick(self::at(158)));
        self::assertSame(143, $season->dueTick(self::at(138 + 119)));
        self::assertSame(144, $season->dueTick(self::at(138 + 120)));
        self::assertSame(145, $season->dueTick(self::at(138 + 120 + 1)));
        self::assertSame(288, $season->dueTick(self::at(2 * 258)));
    }

    public function testNotStarted(): void
    {
        self::assertSame(0, (new Season(1, 6))->dueTick(self::at(1000)));
    }

    private static function season(int $secondsPerTick): Season
    {
        $season = new Season(1, $secondsPerTick);
        $season->start(new \DateTimeImmutable(self::START));

        return $season;
    }

    private static function at(int $seconds): \DateTimeImmutable
    {
        return (new \DateTimeImmutable(self::START))->modify("+{$seconds} seconds");
    }
}
