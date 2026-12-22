<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\Entry;
use App\Chronicle\PhraseBook;
use App\Chronicle\ReportScene;

/** Чем были заняты долго, когда ничего не случалось: засада, застава, осада, держали город, отдых. */
final class IdleNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        $c = $scene->chronicle;
        $total = \count($scene->acts);
        $last = $scene->acts[$total - 1];
        $t = $scene->to - 1;
        $tail = $scene->place($last->cell, $scene->to);
        $terrain = $c->places->terrain($last->cell)->value;
        $ambushFought = [] !== array_filter($scene->events, static fn (Entry $e): bool => 'battle' === $e->type && 'ambush' === $e->string('mode'));
        if ($scene->spent('в засаде') > $total * 0.3 && !$ambushFought) {
            $scene->add($t, 2, $scene->pick('amb_wait|'.$terrain, PhraseBook::AMBUSH_WAIT[$terrain] ?? ['сидим в засаде. Никто не прошёл.']));
        }
        if ($scene->spent('берёт пошлину') > $total * 0.3 && !$scene->has('toll')) {
            $scene->add($t, 2, $scene->pick('duty_wait', ["стоим заставой {$tail}. Никто не проходил.", "застава {$tail}: за полдня ни одного проезжего."]));
        }
        if ($scene->spent('осаждает столицу') > $total * 0.3) {
            $scene->add($t, 4, $scene->pick('siege', [
                'стоим под стенами столицы. Дыма из труб в городе всё меньше: видно, голодают.',
                'держим осаду. Из ворот никто не выходит.',
                'жжём костры под стенами, чтобы в городе видели: мы здесь.',
            ]));
        }
        $holdQuiet = $scene->spent('держит столицу') > $total * 0.5 && !$scene->has('battle', 'capital_taken');
        if ($holdQuiet && $this->besieged($scene)) {
            $holdQuiet = false;
            $scene->add($t, 3, $scene->pick("hold_siege|{$scene->id}", ['город в осаде: под стенами чужой стан, ворота заперты.', 'сидим в осаде. Хлеб делим понемногу, раны сами не заживают.']));
        } elseif ($holdQuiet && $c->blockadeAt($scene->to)) {
            $holdQuiet = false;
            $scene->add($t, 3, $scene->pick("hold_block|{$scene->id}", ['дороги перехвачены, обозы в город не идут. Хлеб на исходе, люди слабеют.', 'подвоза нет: на дорогах чужие заставы. Затянули пояса.']));
        }
        if ($holdQuiet) {
            $scene->add($t, 2, $scene->pick('hold', [
                'держим столицу. Вокруг тихо.',
                'сидим в столице, стережём ворота.',
                'город наш. Дозорные на стенах сменяются каждые два часа.',
                'в столице тихо. Обходим пустые улицы, ищем, что уцелело.',
            ]));
        }
        if ($scene->spent('стоит лагерем') > $total * 0.3) {
            $scene->add($t, 2, 'стояли лагерем, отлёживались у костра.');
        }
        if ($scene->spent('лечится') > 6) {
            $scene->add($t, 2, 'отлёживались в деревне, раны перевязали.');
        }
    }

    /** Под стенами стоит чужая дружина. */
    private function besieged(ReportScene $scene): bool
    {
        foreach ($scene->chronicle->game->bands() as $band) {
            if ($band->id() !== $scene->id && 'осаждает столицу' === $scene->chronicle->at($band->id(), $scene->to)->activity->value) {
                return true;
            }
        }

        return false;
    }
}
