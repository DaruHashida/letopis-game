<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\ReportScene;

/** Столица: нашли, взяли, потеряли; блокада, подпаленные стены, тын, новый венец. */
final class CapitalNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        $c = $scene->chronicle;
        $id = $scene->id;
        foreach ($scene->events as $e) {
            $t = $e->tick;
            if ('found' === $e->type && $id === $e->band()) {
                $scene->add($t, 10, $scene->pick('found', [
                    'вошли в развалины большого города. Стены покосились и почернели, на площади ни души, только ветер гонит снег. Это забытая столица, княже. Мы пришли первыми и встали в ней.',
                    'перед нами большой город, пустой и тихий: стены бревенчатые, почерневшие, над ними каменный собор с пустыми окнами. Это забытая столица. Мы пришли первыми, встали в ней и заперли ворота.',
                ]));
            }
            if ('capital_taken' === $e->type) {
                $from = $e->band('from');
                if ($id === $e->band() && null !== $from && $this->stormedAt($scene, $t)) {
                    // Город взят приступом: об этом скажет строка боя.
                } elseif ($id === $e->band() && null !== $from) {
                    $scene->add($t, 9, 'выбили '.$c->mens($from).' из столицы. Город наш.');
                } elseif ($id === $e->band() && $c->game->world()->capital()->foundBy() !== $id) {
                    $scene->add($t, 8, 'вошли в пустую столицу и встали в ней.');
                } elseif ($from === $id) {
                    $scene->add($t, 9, 'столицу потеряли: в городе теперь '.$c->men($e->int('band')).'.');
                }
            }
            if ('blockade' === $e->type) {
                if ($id === $e->band('owner')) {
                    $scene->add($t, 7, $e->flag('on') ? 'дороги к городу перекрыты заставами: обозы не идут, в городе голод.' : 'дороги к городу снова открыты, обозы пошли.');
                } elseif (\in_array($id, (array) ($e->data['posts'] ?? []), true) && $e->flag('on')) {
                    $scene->add($t, 6, 'дороги к столице теперь перекрыты: обозы в город не идут, там голод.');
                }
            }
            if ('walls_burned' === $e->type) {
                if ($c->holderAt($t + 1) === $id) {
                    $scene->add($t, 7, $scene->pick('sap_own', ['осаждающие подпалили стену: верхний венец сгорел.', 'под стену натаскали хворосту и смолы, верхний венец сгорел. Тушили всем городом.']));
                } elseif ('осаждает столицу' === $c->at($id, $t + 1)->activity->value) {
                    $scene->add($t, 6, $scene->pick('sap_att', ['подпалили стену столицы: верхний венец сгорел.', 'натаскали под стену хворосту и смолы — верхний венец прогорел.']));
                }
            }
            if ('tyn' === $e->type) {
                if ($id === $e->band()) {
                    $scene->add($t, 5, $scene->pick('tyn', ['обнесли город тыном, колья — в сторону ворот.', 'вкопали против ворот тын: из города к нам теперь просто так не выйти.']));
                } elseif ($id === $e->band('owner')) {
                    $scene->add($t, 6, $c->men($e->int('band')).' обнесли город тыном.');
                }
            }
            if ('walls' === $e->type && $id === $e->band()) {
                $scene->add($t, 5, $scene->pick('walls', ['подняли стены на венец: рубили лес прямо за воротами.', 'срубили на гнилую стену новый венец.', 'подняли стены на венец и навесили ворота заново.']));
            }
        }
    }

    private function stormedAt(ReportScene $scene, int $tick): bool
    {
        foreach ($scene->events as $x) {
            if ($x->tick === $tick && 'battle' === $x->type && 'storm' === $x->string('mode')) {
                return true;
            }
        }

        return false;
    }
}
