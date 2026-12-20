<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Random;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Random\SeededRandom;

final class SeededRandomTest extends TestCase
{
    #[TestDox('Броски совпадают с random.Random(46) из Python')]
    public function testSameRollsAsPrototype(): void
    {
        $random = SeededRandom::fromSeed(46);

        self::assertSame(0.8882680764524881, $random->float());
        self::assertSame(0.39999439597101294, $random->float());
        self::assertSame(0.5886201827742321, $random->float());
        self::assertSame(74.39146694171046, $random->uniform(40, 80));
        self::assertSame(4, $random->int(3, 6));
        self::assertSame(4, $random->int(3, 6));
        self::assertSame(3, $random->int(3, 6));
        self::assertSame(0, $random->int(0, 25));
        self::assertSame(2, $random->int(0, 25));
        self::assertSame(25, $random->int(0, 25));
        self::assertSame('б', $random->pick(['а', 'б', 'в']));
        self::assertSame([2, 9, 4, 6, 7, 8, 5, 3, 10, 1], $random->shuffle(range(1, 10)));
        for ($i = 0; $i < 700; ++$i) {
            $random->float();
        }
        self::assertSame(0.39400961024580283, $random->float());
    }

    #[TestDox('Зерно больше 32 бит тоже раскладывается как в Python')]
    public function testLongSeed(): void
    {
        self::assertSame(0.6353574441341173, SeededRandom::fromSeed(4294967295)->float());
        self::assertSame(0.11299430095636409, SeededRandom::fromSeed(4294967296)->float());
        self::assertSame(0.3166448820870279, SeededRandom::fromSeed(9223372036854775807)->float());
    }

    public function testStateRestoresSequence(): void
    {
        $random = SeededRandom::fromSeed(7);
        for ($i = 0; $i < 1000; ++$i) {
            $random->float();
        }
        $restored = SeededRandom::fromState($random->state());

        for ($i = 0; $i < 1000; ++$i) {
            self::assertSame($random->float(), $restored->float());
        }
    }

    public function testBrokenStateIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SeededRandom::fromState('не состояние');
    }

    public function testNegativeSeedIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SeededRandom::fromSeed(-1);
    }

    public function testIntCoversWholeRange(): void
    {
        $random = SeededRandom::fromSeed(1);
        $seen = [];
        for ($i = 0; $i < 500; ++$i) {
            $seen[$random->int(3, 6)] = true;
        }
        ksort($seen);

        self::assertSame([3, 4, 5, 6], array_keys($seen));
        self::assertSame(5, $random->int(5, 5));
    }

    public function testEmptyRangeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SeededRandom::fromSeed(1)->int(2, 1);
    }

    public function testChanceExtremes(): void
    {
        $random = SeededRandom::fromSeed(1);

        self::assertFalse($random->chance(0.0));
        self::assertTrue($random->chance(1.0));
    }

    public function testShuffleKeepsItems(): void
    {
        $shuffled = SeededRandom::fromSeed(1)->shuffle(range(1, 50));
        self::assertNotSame(range(1, 50), $shuffled);
        sort($shuffled);

        self::assertSame(range(1, 50), $shuffled);
        self::assertSame([], SeededRandom::fromSeed(1)->shuffle([]));
    }
}
