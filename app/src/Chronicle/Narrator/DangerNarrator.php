<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\ReportScene;
use App\Chronicle\Words;

/** Гиблые места и крупный зверь. */
final class DangerNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        $c = $scene->chronicle;
        foreach ($scene->events as $e) {
            if ('danger' === $e->type && $scene->id === $e->band()) {
                $cell = $e->cell();
                $head = $scene->place($cell, $e->tick).' '.$c->dangerVerb($cell).'. ';
                $names = $e->names();
                $hurt = $e->data['hurt'] ?? null;
                $kind = $e->data['kind'] ?? null;
                if ([] !== $names) {
                    $text = $head.(1 === \count($names) ? "Погиб {$names[0]}." : 'Погибли '.Words::join($names).'.');
                } elseif (\is_string($hurt) && '' !== $hurt) {
                    $text = $head.match ($kind) {
                        'медведь' => "{$hurt} медведь подмял — ранен тяжело.",
                        'волки' => "Отбились, но порвали всех, а {$hurt} — сильнее прочих.",
                        default => "{$hurt} ранен тяжело.",
                    };
                } elseif ('волки' === $kind) {
                    $text = $head.'Отбились, но покусаны все.';
                } else {
                    $text = $head.$scene->pick('danger_ok', ['Обошлось ранами.', 'Покалечились, но все живы.']);
                }
                $lost = $e->number('furs_lost');
                if ($lost > 0) {
                    $text .= ' Утопили сани: пропало '.Words::furs($lost).'.';
                }
                $delay = $e->int('delay');
                if ($delay > 0) {
                    $text .= ' '.($delay >= 18 ? 'Три часа продирались через бурелом.' : ($delay >= 12 ? 'Два часа выбирались.' : 'Час вытаскивали своих.'));
                }
                if ($e->flag('more')) {
                    $text .= ' По приметам, рядом есть и другое худое место.';
                }
                $scene->add($e->tick, [] !== $names ? 8 : 6, $text);
            }
            if ('beast' === $e->type && $scene->id === $e->band()) {
                $furs = Words::round($e->number('n'));
                $took = 0 !== $furs ? ' Взяли его: '.Words::furs($furs).'.' : '';
                $names = $e->names();
                $scene->add($e->tick, [] !== $names ? 7 : 5, match (true) {
                    [] !== $names => "на промысле вышел крупный зверь, погиб {$names[0]}.{$took}",
                    $e->flag('hurt') => "на промысле вышел крупный зверь и помял одного из наших. Отлежится.{$took}",
                    default => "на промысле вышел крупный зверь, обошлось без ран.{$took}",
                });
            }
        }
    }
}
