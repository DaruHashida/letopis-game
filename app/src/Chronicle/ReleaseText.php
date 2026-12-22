<?php

declare(strict_types=1);

namespace App\Chronicle;

/**
 * Донесение и выпуск одним текстом — так они хранятся и уходят в Telegram: разделы через пустую строку.
 */
final class ReleaseText
{
    /** @param array{title: string, story: list<string>, people: list<string>, info: list<string>, sketch: ?array{rows: list<string>, legend: string, names: list<string>}} $report */
    public static function report(array $report): string
    {
        $sketch = $report['sketch'];

        return self::blocks([
            $report['title'],
            implode(' ', $report['story']),
            implode(' ', $report['people']),
            implode("\n", $report['info']),
            null === $sketch ? '' : implode("\n", [...$sketch['rows'], $sketch['legend'], ...$sketch['names']]),
        ]);
    }

    /** @param array{title: string, news: list<string>, roads: list<string>, market: list<string>, rumors: list<string>, summary: list<string>} $edition */
    public static function edition(array $edition): string
    {
        return self::blocks([
            $edition['title'],
            implode("\n", $edition['news']),
            self::section('Дороги', $edition['roads']),
            self::section('Торг', $edition['market']),
            self::section('Слухи', $edition['rumors']),
            self::section('Итог дня', $edition['summary']),
        ]);
    }

    /** @param list<string> $lines */
    private static function section(string $title, array $lines): string
    {
        return [] === $lines ? '' : $title.":\n".implode("\n", $lines);
    }

    /** @param list<string> $blocks */
    private static function blocks(array $blocks): string
    {
        return implode("\n\n", array_filter($blocks, static fn (string $block): bool => '' !== $block));
    }
}
