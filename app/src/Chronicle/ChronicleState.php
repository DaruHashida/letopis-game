<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Random\SeededRandom;

/**
 * Память летописца между выпусками: его случай, какие строки уже были и когда.
 */
final class ChronicleState
{
    /**
     * @param array<string, list<string>> $used        ключ → строки, что уже звучали, по порядку
     * @param array<string, int>          $rumorsUsed  слух или дорога → номер выпуска, где был
     * @param array<int, int>             $wanderLast  дружина → час выпуска с последним встречным
     * @param array<int, int>             $omenLast    дружина → час выпуска с последней приметой
     * @param array<string, int>          $smokeSeen   дружина и строка о дыме → тик
     * @param ?string                     $capitalNews держатель и осаждающие в прошлом итоге дня
     */
    public function __construct(
        public readonly SeededRandom $random,
        public array $used = [],
        public array $rumorsUsed = [],
        public int $editions = 0,
        public array $wanderLast = [],
        public array $omenLast = [],
        public array $smokeSeen = [],
        public ?string $capitalNews = null,
        public int $outs = 0,
    ) {
    }

    public static function start(int $seed): self
    {
        return new self(SeededRandom::fromSeed($seed));
    }

    /**
     * Одна из строк, но не из четырёх последних под этим ключом.
     *
     * @param non-empty-list<string> $options
     */
    public function pick(string $key, array $options): string
    {
        $recent = \array_slice($this->used[$key] ?? [], -4);
        $fresh = array_values(array_filter($options, static fn (string $o): bool => !\in_array($o, $recent, true)));
        $choice = $this->random->pick([] === $fresh ? $options : $fresh);
        $this->used[$key][] = $choice;

        return $choice;
    }

    public function wasUsed(string $key): bool
    {
        return isset($this->used[$key]);
    }

    /** Отметить один раз; false — уже было. */
    public function once(string $key): bool
    {
        if (isset($this->used[$key])) {
            return false;
        }
        $this->used[$key] = ['1'];

        return true;
    }

    /** @return array{random: string, used: array<string, list<string>>, rumorsUsed: array<string, int>, editions: int, wanderLast: array<int, int>, omenLast: array<int, int>, smokeSeen: array<string, int>, capitalNews: ?string, outs: int} */
    public function toArray(): array
    {
        return [
            'random' => $this->random->state(),
            'used' => $this->used,
            'rumorsUsed' => $this->rumorsUsed,
            'editions' => $this->editions,
            'wanderLast' => $this->wanderLast,
            'omenLast' => $this->omenLast,
            'smokeSeen' => $this->smokeSeen,
            'capitalNews' => $this->capitalNews,
            'outs' => $this->outs,
        ];
    }

    /** @param array{random: string, used: array<string, list<string>>, rumorsUsed: array<string, int>, editions: int, wanderLast: array<int, int>, omenLast: array<int, int>, smokeSeen: array<string, int>, capitalNews: ?string, outs: int} $data */
    public static function fromArray(array $data): self
    {
        return new self(
            SeededRandom::fromState($data['random']),
            $data['used'],
            $data['rumorsUsed'],
            $data['editions'],
            $data['wanderLast'],
            $data['omenLast'],
            $data['smokeSeen'],
            $data['capitalNews'],
            $data['outs'],
        );
    }
}
