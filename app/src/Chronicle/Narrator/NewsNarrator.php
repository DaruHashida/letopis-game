<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\PhraseBook;
use App\Chronicle\ReportScene;

/** Слова стариков о столице, перехваченные обозы с данью. */
final class NewsNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        $c = $scene->chronicle;
        $state = $c->state;
        foreach ($scene->events as $e) {
            if ('ask' === $e->type && $scene->id === $e->band()) {
                $scene->add($e->tick, 7, \sprintf(
                    '%s за %d серебра расспросили стариков про столицу. Говорят: %s отсюда, %s.',
                    $c->places->village($e->cell())[2],
                    (int) $c->game->balance()->askCost,
                    PhraseBook::ON8[$e->string('side')],
                    PhraseBook::FAR[$e->string('far')],
                ));
            }
            if ('intercept' === $e->type) {
                if ($scene->id === $e->band() && $state->once("icpt|{$scene->id}|{$scene->to}")) {
                    $scene->add($e->tick, 6, $scene->pick('icpt', ['на старой дороге перехватили обоз с данью для столицы. Серебро наше.', 'опять перехватили обоз, что шёл в столицу. Возчики разбежались.']));
                } elseif ($scene->id === $e->band('owner') && $state->once("icpt_o|{$scene->id}|{$scene->to}")) {
                    $scene->add($e->tick, 7, 'обозы с данью не доходят: кто-то перехватывает их на старых дорогах.');
                }
            }
        }
    }
}
