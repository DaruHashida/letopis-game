<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\PhraseBook;
use App\Chronicle\Places;
use App\Chronicle\ReportScene;
use App\Chronicle\Words;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

/** Встречный человек с правдивой вестью: деревня неподалёку, где неспокойно, старая дорога, большая дружина. */
final class WandererNarrator implements EventNarrator
{
    private const PAUSE = 60;
    private const CHANCE = 0.35;

    public function tell(ReportScene $scene): void
    {
        $state = $scene->chronicle->state;
        $enters = $scene->own('enter');
        if ([] === $enters || [] !== $scene->battleTicks() || $scene->to - ($state->wanderLast[$scene->id] ?? -999) <= self::PAUSE
            || $state->random->float() >= self::CHANCE) {
            return;
        }
        $tick = $enters[array_key_last($enters)]->tick;
        $news = $this->news($scene, $tick);
        if (null !== $news) {
            $state->wanderLast[$scene->id] = $scene->to;
            $scene->add($tick, 6, $news);
        }
    }

    private function news(ReportScene $scene, int $tick): ?string
    {
        $c = $scene->chronicle;
        $random = $c->state->random;
        $world = $c->game->world();
        $pos = $c->at($scene->id, $tick)->cell;
        $terrain = $c->places->terrain($pos);
        if (Terrain::Capital === $terrain) {
            return null;
        }
        [$who, $gender] = $random->pick(PhraseBook::WANDERERS);
        if (Terrain::Village === $terrain) {
            $lead = static fn (string $x): string => Words::cap($c->places->village($pos)[2].' деревенские').' рассказали: '.$x;
        } else {
            $say = 'p' === $gender ? 'говорят' : 'говорит';
            $met = ['m' => 'попался', 'f' => 'попалась', 'p' => 'попались'][$gender];
            $lead = static fn (string $x): string => "навстречу {$met} {$who}. ".Words::cap($say).", что {$x}";
        }
        $facts = [];
        $known = $c->places->knownVillages($scene->id, $scene->to);
        $nearest = null;
        foreach ($world->villages() as $village) {
            $cell = $village->cell();
            if (!Places::contains($known, $cell) && $cell->manh($pos) <= 7 && (null === $nearest || $cell->manh($pos) < $nearest->manh($pos))) {
                $nearest = $cell;
            }
        }
        if (null !== $nearest) {
            $side = Words::side($pos, $nearest);
            if (null !== $side) {
                $facts[] = $lead(PhraseBook::ON_SIDE[$side].' отсюда, '.Words::hoursAway($nearest->manh($pos) * 10).', есть деревня '.$c->places->village($nearest)[0].'.');
            }
        }
        $busy = null;
        foreach ($c->history->between($scene->to - 72, $scene->to) as $e) {
            if (('toll' === $e->type || ('battle' === $e->type && 'ambush' === $e->string('mode'))) && $c->tollCell($e)->manh($pos) <= 8) {
                $busy = $e;
            }
        }
        if (null !== $busy) {
            $facts[] = $lead($c->places->place($c->tollCell($busy), $scene->id, $scene->to).' неспокойно: '
                .('toll' === $busy->type ? 'там берут плату с проходящих.' : 'там кого-то перехватили из засады.'));
        }
        $capitalKnown = $c->capitalKnownAt($scene->id);
        if (null === $capitalKnown || $capitalKnown > $scene->to) {
            $road = $this->nearestRoad($scene, $pos);
            if (null !== $road && $random->float() < 0.6) {
                $side = Words::side($pos, $road);
                if (null !== $side) {
                    $facts[] = 'у нашего костра грелся старик. Помнит, что в молодости ходил по мощёной дороге, где-то '.PhraseBook::ON_SIDE[$side].' отсюда.';
                }
            }
        }
        foreach ($c->game->bands() as $band) {
            if ($band->id() === $scene->id) {
                continue;
            }
            $row = $c->at($band->id(), $tick);
            $n = \count($row->names);
            if ($n >= 5 && $row->cell->manh($pos) >= 2 && $row->cell->manh($pos) <= 6) {
                $side = Words::side($pos, $row->cell);
                if (null !== $side) {
                    $facts[] = $lead(PhraseBook::TO_SIDE[$side].' отсюда стоит большая дружина, человек '.($n + $random->pick([0, 1])).'.');
                    break;
                }
            }
        }
        $facts = array_values(array_filter($facts, fn (string $f): bool => !$c->state->wasUsed($this->key($scene, $f))));
        if ([] === $facts) {
            return null;
        }
        $fact = $random->pick($facts);
        $c->state->once($this->key($scene, $fact));

        return $fact;
    }

    /** Старая дорога ближе двенадцати клеток: по x, потом по y, при равной дали — первая. */
    private function nearestRoad(ReportScene $scene, Cell $pos): ?Cell
    {
        $world = $scene->chronicle->game->world();
        $nearest = null;
        for ($x = 0; $x < $world->size(); ++$x) {
            for ($y = 0; $y < $world->size(); ++$y) {
                $cell = new Cell($x, $y);
                if (Terrain::Road === $world->terrain($cell) && $cell->manh($pos) <= 12 && (null === $nearest || $cell->manh($pos) < $nearest->manh($pos))) {
                    $nearest = $cell;
                }
            }
        }

        return $nearest;
    }

    /** Одну весть дружина слышит раз: по её сути, без того, кто рассказал. */
    private function key(ReportScene $scene, string $fact): string
    {
        $parts = explode('. ', $fact, 2);

        return $scene->id.'|'.$parts[array_key_last($parts)];
    }
}
