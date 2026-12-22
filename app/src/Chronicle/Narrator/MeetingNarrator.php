<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\PhraseBook;
use App\Chronicle\ReportScene;
use App\Chronicle\Words;
use Poka\Engine\World\Terrain;

/** Встречи, плата и мзда, кто от кого ушёл, уход из голодного города. */
final class MeetingNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        $c = $scene->chronicle;
        $id = $scene->id;
        $battles = $scene->battleTicks();
        foreach ($scene->events as $e) {
            $t = $e->tick;
            if ('meet' === $e->type && $id === $e->band() && !$this->nearBattle($t, $battles)) {
                $other = $e->int('other');
                $on = $e->int('on');
                $count = $on > 1 ? 'их '.(PhraseBook::COUNT_PEOPLE[$on] ?? (string) $on) : 'там всего один человек';
                $atCapital = Terrain::Capital === $c->places->terrain($e->cell());
                if ($atCapital && $c->holderAt($t) === $id) {
                    $scene->add($t, 5, $on > 1
                        ? "к городу подходили {$c->men($other)}, {$count}. Постояли под стенами и ушли."
                        : "к городу подходил один человек из людей {$c->genitive($other)}. Постоял под стенами и ушёл.");
                } elseif ($atCapital && $c->holderAt($t) === $other) {
                    $scene->add($t, 5, "подошли к столице: в городе сидят {$c->men($other)}, {$count}. На приступ не пошли, отошли от стен.");
                } else {
                    $place = $scene->place($e->cell(), $t);
                    $scene->add($t, 5, $scene->pick('meet', [
                        "{$place} встретили {$c->mens($other)}, {$count}. Разошлись, друг друга не тронули.",
                        "{$place} столкнулись с {$c->withMen($other)}, {$count}. Постояли и разошлись.",
                    ]));
                }
            } elseif ('toll' === $e->type) {
                $what = 'мзда' === $e->string('kind') ? 'мзду' : 'плату за проход';
                $furs = $e->int('furs');
                $silver = $e->int('silver');
                $got = implode(' и ', array_filter([0 !== $furs ? Words::furs($furs) : '', 0 !== $silver ? "серебра {$silver}" : '']));
                if ($id === $e->int('frm')) {
                    $scene->add($t, 7, "{$c->men($e->int('to'))} потребовали {$what}. ".('' !== $got ? "Отдали {$got}." : 'Отдавать было нечего, так и сказали.'));
                } else {
                    $scene->add($t, 6, '' !== $got ? "взяли {$what} с {$c->mens($e->int('frm'))}: {$got}." : "потребовали {$what} с {$c->mens($e->int('frm'))}, а взять с них нечего.");
                }
            } elseif ('escaped' === $e->type) {
                if ($id === $e->band()) {
                    $scene->add($t, 5, "ушли от {$c->mens($e->int('frm'))}, боя не приняли.");
                } elseif ($id === $e->int('frm')) {
                    $scene->add($t, 5, "{$c->men($e->int('band'))} от нас ушли.");
                }
            } elseif ('toll_refused' === $e->type && $id === $e->int('frm')) {
                $scene->add($t, 5, "{$c->men($e->int('to'))} требовали с нас плату. Мы отказали.");
            } elseif ('left_city' === $e->type && $id === $e->band()) {
                $scene->add($t, 8, 'блокада' === $e->string('why')
                    ? 'люди изранены, хлеба нет. Ушли из города, пока есть кому уходить.'
                    : 'люди изранены, хлеба нет, под стенами чужой стан. Ушли из города, пока есть кому уходить.');
            }
        }
    }

    /** @param list<int> $battles */
    private function nearBattle(int $tick, array $battles): bool
    {
        foreach ($battles as $battle) {
            if (abs($tick - $battle) <= 2) {
                return true;
            }
        }

        return false;
    }
}
