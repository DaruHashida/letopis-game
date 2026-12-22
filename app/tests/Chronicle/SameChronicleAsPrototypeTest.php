<?php

declare(strict_types=1);

namespace App\Tests\Chronicle;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Летопись сезона с ботами — та же, что у прототипа (dump_letopis.py), и без огрехов в тексте.
 */
final class SameChronicleAsPrototypeTest extends TestCase
{
    /** Чего в тексте летописи быть не должно. */
    private const FLAWS = [
        'None' => '/None/u',
        'скобки' => '/[{}\[\]]/u',
        '«1 мехов»' => '/(?<!\d)1 мехов/u',
        'двойной пробел' => '/  /u',
        'пробел перед знаком' => '/ [.,;:]/u',
    ];

    #[TestDox('Тот же сезон — те же выпуски и донесения, что у прототипа')]
    public function testSameChronicleAsPrototype(): void
    {
        foreach (self::seeds() as $seed => $hash) {
            self::assertSame($hash, hash('sha256', self::dump($seed)), "сид {$seed}");
        }
    }

    #[TestDox('В летописи нет None, скобок, «1 мехов» и лишних пробелов')]
    public function testTextHasNoFlaws(): void
    {
        foreach (array_keys(self::seeds()) as $seed) {
            foreach (explode("\n", trim(self::dump($seed))) as $line) {
                $text = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
                self::assertIsArray($text);
                // В чертеже — значки карты, а не слова.
                unset($text[array_key_last($text)]['sketch']);
                array_walk_recursive($text, static function (mixed $words) use ($seed): void {
                    if (!\is_string($words)) {
                        return;
                    }
                    foreach (self::FLAWS as $flaw => $pattern) {
                        self::assertDoesNotMatchRegularExpression($pattern, $words, "сид {$seed}: {$flaw}");
                    }
                });
            }
        }
    }

    /** Сезон с летописью считается не сразу: оба теста берут один и тот же. */
    private static function dump(int $seed): string
    {
        static $dumps = [];

        return $dumps[$seed] ??= ChronicleDump::ofSeed($seed);
    }

    /** @return array<int, string> сид → sha256 летописи прототипа */
    private static function seeds(): array
    {
        $seeds = [];
        foreach (file(__DIR__.'/letopis.sha256', \FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            [$seed, $hash] = explode(' ', $line);
            $seeds[(int) $seed] = $hash;
        }
        self::assertNotEmpty($seeds);

        return $seeds;
    }
}
