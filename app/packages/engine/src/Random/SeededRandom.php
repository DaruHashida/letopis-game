<?php

declare(strict_types=1);

namespace Poka\Engine\Random;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Адаптер над Randomizer с Mt19937. Одно зерно — один и тот же сезон.
 *
 * Зерно и способ получать числа — как в `random.Random` Python, на котором написан прототип:
 * тот же сид даёт те же броски, и мир можно сверить с прототипом клетка в клетку.
 * Сам по себе Mt19937 в PHP и Python один, но PHP иначе раскладывает зерно по состоянию
 * и иначе собирает из него дроби и целые из промежутка.
 */
final class SeededRandom implements RandomSource
{
    private const STATE_SIZE = 624;
    private const MASK_32 = 0xFFFFFFFF;

    private readonly Randomizer $randomizer;

    private function __construct(private readonly Mt19937 $engine)
    {
        $this->randomizer = new Randomizer($engine);
    }

    public static function fromSeed(int $seed): self
    {
        if ($seed < 0) {
            throw new \InvalidArgumentException('Зерно сезона не бывает отрицательным.');
        }

        $words = array_map(static fn (int $word): string => bin2hex(pack('V', $word)), self::spreadSeed($seed));
        $engine = new Mt19937(0);
        // Указатель в конце состояния: первый же бросок перемешает его, как в Python.
        $engine->__unserialize([[], [...$words, self::STATE_SIZE, \MT_RAND_MT19937]]);

        return new self($engine);
    }

    public static function fromState(string $state): self
    {
        $engine = @unserialize($state, ['allowed_classes' => [Mt19937::class]]);
        if (!$engine instanceof Mt19937) {
            throw new \InvalidArgumentException('Состояние генератора случая испорчено.');
        }

        return new self($engine);
    }

    public function state(): string
    {
        return serialize($this->engine);
    }

    public function float(): float
    {
        $high = $this->next32() >> 5;
        $low = $this->next32() >> 6;

        return ($high * 67108864.0 + $low) / 9007199254740992.0;
    }

    public function uniform(float $lo, float $hi): float
    {
        return $lo + ($hi - $lo) * $this->float();
    }

    public function int(int $min, int $max): int
    {
        return $min + $this->below($max - $min + 1);
    }

    public function chance(float $p): bool
    {
        return $this->float() < $p;
    }

    public function pick(array $items): mixed
    {
        return $items[$this->below(\count($items))];
    }

    public function shuffle(array $items): array
    {
        for ($i = \count($items) - 1; $i > 0; --$i) {
            $j = $this->below($i + 1);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return array_values($items);
    }

    /** Целое из [0, $n): берём столько бит, сколько нужно для $n, лишнее отбрасываем и бросаем снова. */
    private function below(int $n): int
    {
        if ($n < 1 || $n > self::MASK_32) {
            throw new \InvalidArgumentException(\sprintf('Нельзя выбрать одно из %d.', $n));
        }

        $shift = 32 - \strlen(decbin($n));
        do {
            $value = $this->next32() >> $shift;
        } while ($value >= $n);

        return $value;
    }

    private function next32(): int
    {
        /** @var array{1: int} $word */
        $word = unpack('V', $this->randomizer->getBytes(4));

        return $word[1];
    }

    /**
     * Раскладывает зерно по состоянию: init_by_array из эталонного Mt19937.
     *
     * @return list<int> 624 слова по 32 бита
     */
    private static function spreadSeed(int $seed): array
    {
        $key = [$seed & self::MASK_32];
        if ($seed > self::MASK_32) {
            $key[] = $seed >> 32;
        }

        $state = [19650218];
        for ($i = 1; $i < self::STATE_SIZE; ++$i) {
            $state[$i] = self::multiply(1812433253, self::folded($state[$i - 1])) + $i & self::MASK_32;
        }

        $i = 1;
        $j = 0;
        for ($k = 0; $k < self::STATE_SIZE; ++$k) {
            $state[$i] = ($state[$i] ^ self::multiply(self::folded($state[$i - 1]), 1664525)) + $key[$j] + $j & self::MASK_32;
            $j = ($j + 1) % \count($key);
            if (self::STATE_SIZE === ++$i) {
                $state[0] = $state[self::STATE_SIZE - 1];
                $i = 1;
            }
        }
        for ($k = 0; $k < self::STATE_SIZE - 1; ++$k) {
            $state[$i] = ($state[$i] ^ self::multiply(self::folded($state[$i - 1]), 1566083941)) - $i & self::MASK_32;
            if (self::STATE_SIZE === ++$i) {
                $state[0] = $state[self::STATE_SIZE - 1];
                $i = 1;
            }
        }
        $state[0] = 0x80000000;

        return array_values($state);
    }

    private static function folded(int $word): int
    {
        return $word ^ $word >> 30;
    }

    /** Произведение по модулю 2³²: множители до 31 бита с 32-битным словом помещаются в int64. */
    private static function multiply(int $a, int $b): int
    {
        return $a * $b & self::MASK_32;
    }
}
