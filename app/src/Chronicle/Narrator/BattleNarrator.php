<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\Entry;
use App\Chronicle\ReportScene;
use App\Chronicle\Words;

/** Бои: одинаковые стычки с одной и той же дружиной — одной строкой. */
final class BattleNarrator implements EventNarrator
{
    private const TIMES = [2 => 'дважды', 3 => 'трижды', 4 => 'четырежды'];

    public function tell(ReportScene $scene): void
    {
        $groups = [];
        foreach ($scene->events as $e) {
            if ('battle' === $e->type) {
                $weAttacked = $scene->id === $e->int('att');
                $won = $scene->id === $e->int('win');
                $groups[implode('|', [$this->other($scene, $e), $e->string('mode'), (int) $weAttacked, (int) $won])][] = $e;
            }
        }
        $merged = [];
        foreach ($groups as $group) {
            if (\count($group) < 2) {
                continue;
            }
            $scene->add($group[array_key_last($group)]->tick, 9, $this->repeated($scene, $group));
            foreach ($group as $e) {
                $merged[] = $e;
            }
        }
        foreach ($scene->events as $e) {
            if ('battle' === $e->type && !\in_array($e, $merged, true)) {
                $scene->add($e->tick, 9, $this->single($scene, $e));
            }
        }
    }

    /** @param non-empty-list<Entry> $group */
    private function repeated(ReportScene $scene, array $group): string
    {
        $c = $scene->chronicle;
        $first = $group[0];
        $other = $this->other($scene, $first);
        $weAttacked = $scene->id === $first->int('att');
        $won = $scene->id === $first->int('win');
        $n = \count($group);
        $times = self::TIMES[$n] ?? "{$n} раз";
        $each = 2 === $n ? 'оба раза' : 'каждый раз';
        $fallen = array_merge([], ...array_map(static fn (Entry $e): array => $e->fallen($scene->id), $group));
        $text = match (true) {
            'ambush' === $first->string('mode') && $weAttacked => "{$times} били из засады по людям {$c->genitive($other)}, и {$each} ".($won ? 'брали верх.' : 'они оказались сильнее.'),
            'ambush' === $first->string('mode') => $c->men($other)." {$times} нападали на нас из засады. ".Words::cap($each).($won ? ' отбились.' : ' потеряли добычу.'),
            $weAttacked => "{$times} нападали на {$c->mens($other)}. ".Words::cap($each).($won ? ' взяли верх.' : ' нас отбили.'),
            default => $c->men($other)." {$times} нападали на нас. ".Words::cap($each).($won ? ' отбились.' : ' не устояли.'),
        };
        if ([] !== $fallen) {
            $text .= \count($fallen) > 1 ? ' Погибли '.Words::join($fallen).'.' : " Погиб {$fallen[0]}.";
        }

        return $text;
    }

    private function single(ReportScene $scene, Entry $e): string
    {
        $c = $scene->chronicle;
        $place = $scene->place($e->cell(), $e->tick);
        $other = $this->other($scene, $e);
        $weAttacked = $scene->id === $e->int('att');
        $won = $scene->id === $e->int('win');
        $text = match ($e->string('mode')) {
            'ambush' => $weAttacked
                ? "из засады {$place} ударили на {$c->mens($other)}. ".($won
                    ? $scene->pick('amb_w', ['Взяли их врасплох, они бросили мешки и бежали.', 'Они не успели взяться за оружие. Добыча наша.'])
                    : $scene->pick('amb_fail', ['Но они оказались сильнее и погнали нас самих.', 'Просчитались: их было больше, пришлось бежать.', 'Не вышло: они устояли и отогнали нас.']))
                : "{$place} на нас из засады ударили {$c->men($other)}. ".($won
                    ? 'Мы не ждали, но отбились.'
                    : $scene->pick('amb_l', ['Взяли врасплох и отобрали большую часть добычи.', 'Не успели опомниться, потеряли меха и серебро.'])),
            'storm' => $weAttacked
                ? "пошли на приступ столицы, которую держали {$c->men($other)}. ".($won ? 'Стены взяли, город наш.' : 'Со стен нас отбили, отошли.')
                : "{$c->men($other)} пошли на приступ. ".($won ? 'Приступ отбили.' : 'Стены не удержали.'),
            'sortie' => $weAttacked
                ? "вышли из города на {$c->mens($other)}, что стояли под стенами. ".($won ? 'Отогнали их.' : 'Неудачно, вернулись за стены.')
                : 'из города на нас сделали вылазку. '.($won ? 'Устояли.' : 'Пришлось отойти от стен.'),
            default => $weAttacked
                ? "{$place} напали на {$c->mens($other)}. ".($won
                    ? $scene->pick('att_w', ['Взяли верх.', 'Побили их и забрали часть добычи.', 'Они не устояли.'])
                    : $scene->pick('att_l', ['Не одолели, отступили.', 'Просчитались, нас побили.']))
                : "{$place} на нас напали {$c->men($other)}. ".($won
                    ? $scene->pick('def_w', ['Отбились.', 'Отбились и прогнали их.'])
                    : $scene->pick('def_l', ['Не устояли, отступили.', 'Нас побили и отобрали часть добычи.'])),
        };
        $glory = $e->int('glory');
        if ($glory >= 5) {
            $text .= $won ? " С победой к нам перешла и часть их славы: {$glory}." : " С поражением ушла и часть нашей славы: {$glory}.";
        }
        $fallen = $e->fallen($scene->id);
        if (1 === \count($fallen)) {
            $text .= " Погиб {$fallen[0]}.";
        } elseif ([] !== $fallen) {
            $text .= ' Погибли '.Words::join($fallen).'.';
        }

        return $text;
    }

    private function other(ReportScene $scene, Entry $e): int
    {
        return $scene->id === $e->int('att') ? $e->int('dfn') : $e->int('att');
    }
}
