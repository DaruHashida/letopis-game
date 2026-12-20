<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Support;

use Poka\Engine\Random\RandomSource;

/**
 * Случай по списку: каждое обращение берёт следующее заготовленное число.
 * Дроби — для float(), uniform() и chance(); целые — для int() и номера в pick(). shuffle() порядок не меняет.
 */
final class ScriptedRandom implements RandomSource
{
    /** @var list<int|float> */
    private array $script;

    public function __construct(int|float ...$script)
    {
        $this->script = array_values($script);
    }

    public function float(): float
    {
        return (float) $this->take();
    }

    public function uniform(float $lo, float $hi): float
    {
        return $lo + ($hi - $lo) * $this->float();
    }

    public function int(int $min, int $max): int
    {
        $value = (int) $this->take();
        if ($value < $min || $value > $max) {
            throw new \LogicException(\sprintf('Заготовлено %d, а просят от %d до %d.', $value, $min, $max));
        }

        return $value;
    }

    public function chance(float $p): bool
    {
        return $this->float() < $p;
    }

    public function pick(array $items): mixed
    {
        return $items[$this->int(0, \count($items) - 1)];
    }

    public function shuffle(array $items): array
    {
        return $items;
    }

    public function isSpent(): bool
    {
        return [] === $this->script;
    }

    private function take(): int|float
    {
        return array_shift($this->script) ?? throw new \LogicException('Заготовленный случай кончился.');
    }
}
