<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\Chronicle;
use App\Chronicle\Entry;
use App\Chronicle\PhraseBook;
use App\Chronicle\ReportScene;
use App\Chronicle\Words;
use Poka\Engine\World\Terrain;

/** Путь: куда шли, что открыли, приметы худого места, дым чужого лагеря, могилы своих. */
final class PathNarrator implements EventNarrator
{
    private const OMEN_PAUSE = 12;
    private const GRAVE_AGE = 36;

    public function tell(ReportScene $scene): void
    {
        $enters = $scene->own('enter');
        if ([] === $enters) {
            return;
        }
        $this->walk($scene, $enters);
        $this->discoveries($scene, $enters);
        $this->omen($scene, $enters);
        $this->smoke($scene, $enters);
        $this->graves($scene, $enters);
    }

    /** @param non-empty-list<Entry> $enters */
    private function walk(ReportScene $scene, array $enters): void
    {
        $side = Words::side($enters[0]->cell('frm'), $enters[array_key_last($enters)]->cell());
        if (null === $side) {
            return;
        }
        $to = PhraseBook::ON_SIDE[$side];
        $firsts = \count(array_filter($enters, static fn (Entry $e): bool => $e->flag('first')));
        $scene->add($enters[0]->tick, 2, $firsts >= 2
            ? $scene->pick('walk_new', ["шли {$to} нехожеными местами.", "разведывали {$to}, места незнакомые.", "пробирались {$to} без троп."])
            : $scene->pick('walk', ["шли {$to} знакомыми местами.", "ушли {$to}."]));
    }

    /** @param non-empty-list<Entry> $enters */
    private function discoveries(ReportScene $scene, array $enters): void
    {
        $places = $scene->chronicle->places;
        $roads = $scene->chronicle->game->world()->roads();
        $gotRoad = false;
        $gotCity = false;
        foreach ($enters as $e) {
            foreach ($e->cells('new_v') as $village) {
                $scene->add($e->tick, 6, 'вышли к деревне '.$places->village($village)[0].'. Раньше о ней не слыхали.');
            }
            $newRoads = $e->cells('new_r');
            if ([] !== $newRoads && !$gotRoad) {
                $gotRoad = true;
                $from = $newRoads[0];
                $ahead = $from;
                for ($i = 0; $i < 4; ++$i) {
                    $ahead = $roads->next($ahead) ?? $ahead;
                }
                $to = PhraseBook::ON_SIDE[Words::side($from, $ahead) ?? Words::side($e->cell(), $from) ?? 'N'];
                $scene->add($e->tick, 6, $scene->pick('road', [
                    "нащупали под снегом камни старой мостовой. Дорога уходит {$to}.",
                    "нашли старую мощёную дорогу. Такие, говорят, вели к столице. Тянется {$to}.",
                ]));
            }
            $city = $e->cells('new_c');
            if ([] !== $city && !$gotCity) {
                $gotCity = true;
                $to = PhraseBook::ON_SIDE[Words::side($e->cell(), $city[0]) ?? 'N'];
                $scene->add($e->tick, 8, "увидели {$to} за деревьями городские стены и купол каменного собора. Там большой пустой город.");
            }
        }
    }

    /**
     * Примета худого места рядом — не чаще раза в двенадцать тиков.
     *
     * @param non-empty-list<Entry> $enters
     */
    private function omen(ReportScene $scene, array $enters): void
    {
        $c = $scene->chronicle;
        $state = $c->state;
        $hit = [];
        foreach ($scene->own('danger') as $danger) {
            $hit[$danger->cell()->key()] = true;
        }
        $omens = array_values(array_filter($enters, static fn (Entry $e): bool => $e->flag('first') && $e->flag('wolves') && !isset($hit[$e->cell()->key()])));
        if ([] === $omens || $scene->to - ($state->omenLast[$scene->id] ?? -999) <= self::OMEN_PAUSE) {
            return;
        }
        $e = $omens[array_key_last($omens)];
        $cell = $e->cell();
        $terrain = $c->places->terrain($cell)->value;
        $place = $scene->place($cell, $e->tick);
        $world = $c->game->world();
        $kinds = [];
        foreach ($cell->neighbours8($world->size()) as $near) {
            $kind = $world->dangerAt($near);
            if (null !== $kind) {
                $kinds[] = $kind->value;
            }
        }
        $pool = \in_array($terrain, ['V', 'C'], true) || [] === $kinds ? (PhraseBook::OMENS[$terrain] ?? throw new \LogicException('В горы не ходят.')) : PhraseBook::OMENS_BY_KIND[$state->random->pick($kinds)];
        $text = str_replace('{pl}', $place, $scene->pick('omen|'.$terrain.'|'.implode('|', $pool), $pool));
        $scene->omen = $text;
        $scene->add($e->tick, 3, Words::decap($text).' '.$scene->pick('omen_tail', PhraseBook::OMEN_TAIL));
        $state->omenLast[$scene->id] = $scene->to;
    }

    /**
     * Дым чужого лагеря — когда в эти полсуток ни с кем не встречались, и про один лагерь не чаще раза в двое суток.
     *
     * @param non-empty-list<Entry> $enters
     */
    private function smoke(ReportScene $scene, array $enters): void
    {
        $smoke = array_values(array_filter($enters, static fn (Entry $e): bool => $e->flag('smoke')));
        if ([] === $smoke || $scene->has('meet')) {
            return;
        }
        $state = $scene->chronicle->state;
        $text = $this->smokeText($scene, $smoke[0]);
        $key = $scene->id.'|'.$text;
        if (null === $text || $smoke[0]->tick - ($state->smokeSeen[$key] ?? -999) < 2 * $scene->chronicle->game->balance()->ticksPerDay) {
            return;
        }
        $state->smokeSeen[$key] = $smoke[0]->tick;
        $scene->add($smoke[0]->tick, 6, $text);
    }

    /** Дым чужого лагеря: где, много ли их против нас, стоят или идут и куда. */
    private function smokeText(ReportScene $scene, Entry $enter): ?string
    {
        $c = $scene->chronicle;
        $t = $enter->tick;
        $here = $enter->cell();
        $seen = null;
        foreach ($c->game->bands() as $band) {
            if ($band->id() === $scene->id) {
                continue;
            }
            $row = $c->at($band->id(), $t);
            $n = \count($row->names);
            if ($n > 0 && $row->cell->cheb($here) <= 1 && 'в засаде' !== $row->activity->value && !$c->at($band->id(), $t + 1)->quiet
                && (null === $seen || $n > \count($seen->names))) {
                $seen = $row;
            }
        }
        if (null === $seen) {
            return null;
        }
        $n = \count($seen->names);
        $ratio = $n / max(1, \count($c->at($scene->id, $t)->names));
        $size = match (true) {
            $n <= 3 => 'их двое-трое',
            $ratio >= 1.8 => 'их вдвое больше, чем нас',
            $ratio >= 1.2 => 'их больше, чем нас',
            $ratio > 0.8 => 'их примерно столько же, сколько нас',
            default => 'их меньше, чем нас',
        };
        $place = $scene->place($seen->cell, $t);
        $terrain = $c->places->terrain($seen->cell);
        $label = Chronicle::label($seen);
        if (self::startsWith($label, ['идёт', 'несёт', 'разведывает', 'уходит'])) {
            $side = Words::side($c->at($seen->bandId, max(1, $t - 6))->cell, $seen->cell);
            $went = null === $side ? 'ушли совсем недавно' : 'ушли '.PhraseBook::ON_SIDE[$side];

            return Terrain::Village === $terrain
                ? "{$place} говорят, что мимо проходили чужие: {$went}. Говорят, {$size}."
                : "{$place} нашли свежее кострище и следы чужих: {$went}. По следам {$size}.";
        }

        return match ($terrain) {
            Terrain::Village => "{$place} стоят чужие люди. Говорят, {$size}.",
            Terrain::Capital => 'над столицей дым из труб: в городе кто-то сидит.',
            default => "{$place} видели дым чужих костров: там ".(self::startsWith($label, ['промышл', 'охотится']) ? 'промышляют' : 'стоят лагерем').'.',
        };
    }

    /** @param non-empty-list<Entry> $enters */
    private function graves(ReportScene $scene, array $enters): void
    {
        $c = $scene->chronicle;
        foreach ($enters as $e) {
            foreach ($c->graves($scene->id) as [$tick, $cell, $name]) {
                if ($tick < $e->tick - self::GRAVE_AGE && $cell->equals($e->cell()) && $c->state->once("grave|{$scene->id}|{$name}")) {
                    $scene->add($e->tick, 6, "прошли мимо места, где погиб {$name}. Постояли, сняли шапки.");
                    break;
                }
            }
        }
    }

    /** @param list<string> $prefixes */
    private static function startsWith(string $text, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($text, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
