<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\Entry;
use App\Chronicle\ReportScene;
use App\Chronicle\Words;

/** Умершие от голода и холода, разгром, новая дружина. */
final class LossNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        foreach (['голод', 'холод'] as $why) {
            $starved = array_values(array_filter($scene->own('starved'), static fn (Entry $e): bool => $why === $e->string('why')));
            if ([] === $starved) {
                continue;
            }
            $names = array_merge(...array_map(static fn (Entry $e): array => $e->names(), $starved));
            $one = 1 === \count($names);
            $who = $one ? $names[0] : Words::join($names);
            $scene->add($starved[0]->tick, 7, 'голод' === $why
                ? ($one ? "от голода умер {$who}: был изранен, а хлеба в городе нет." : "от голода умерли {$who}: были изранены, а хлеба в городе нет.")
                : 'в стане под стенами от холода '.($one ? 'умер' : 'умерли')." {$who}.");
        }
        foreach ($scene->events as $e) {
            if (\in_array($e->type, ['wiped', 'out'], true) && $scene->id === $e->band()) {
                $scene->add($e->tick + 0.5, 10, $this->wiped($scene, $e));
            }
            if ('respawn' === $e->type && $scene->id === $e->band()) {
                $names = $scene->chronicle->at($scene->id, $e->tick + 1)->names;
                $scene->add($e->tick, 9, 'собрали новую дружину: '.Words::join($names).'. Начинаем с пустыми руками.');
            }
        }
    }

    private function wiped(ReportScene $scene, Entry $e): string
    {
        $why = $e->string('why');
        $by = $e->band('by');
        if ('распалась' === $why) {
            $text = 'второй вечер нечем было платить, и люди разошлись все до одного. Дружины больше нет.';
        } elseif ('вымерла' === $why) {
            $last = array_values(array_filter($scene->events, static fn (Entry $x): bool => $x->tick === $e->tick && 'starved' === $x->type && $scene->id === $x->band()));
            $names = array_merge([], ...array_map(static fn (Entry $x): array => $x->names(), $last));
            $cause = [] !== $last && 'холод' === $last[0]->string('why') ? 'от холода' : 'от голода';
            $text = [] === $names
                ? "{$cause} умерли последние. Дружины больше нет."
                : $cause.' '.(1 === \count($names) ? 'умер последний — ' : 'умерли последние — ').Words::join($names).'. Дружины больше нет.';
        } elseif (null !== $by) {
            $text = 'дружину разбили '.$scene->chronicle->men($by).'. Не уцелел никто.';
        } else {
            $text = 'дружина сгинула в глуши.';
        }
        if ('out' === $e->type) {
            $text .= \in_array($why, ['распалась', 'вымерла'], true)
                ? ' Второй раз за поход остались без людей. Собрать новых не на что, поход окончен.'
                : ' Это второй разгром. Людей больше не собрать, поход окончен.';
        }

        return $text;
    }
}
