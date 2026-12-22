<?php

declare(strict_types=1);

namespace App\Chronicle\Narrator;

use App\Chronicle\Entry;
use App\Chronicle\PhraseBook;
use App\Chronicle\ReportScene;
use App\Chronicle\Words;
use Poka\Engine\World\Terrain;

/** Хозяйство: промысел, мыт, торг, наём, дезертиры, пустые леса и пропущенные шаги. */
final class EconomyNarrator implements EventNarrator
{
    public function tell(ReportScene $scene): void
    {
        $c = $scene->chronicle;
        $balance = $c->game->balance();
        $hunts = $scene->own('hunt');
        $caught = array_sum(array_map(static fn (Entry $e): int|float => $e->number('n'), $hunts));
        if ([] !== $hunts && $caught >= 3) {
            $last = $hunts[array_key_last($hunts)];
            $scene->add($last->tick, 3, 'промышляли '.$scene->place($last->cell(), $scene->to).', добыли '.Words::furs($caught).'.');
            if ([] !== array_filter($hunts, static fn (Entry $e): bool => $e->flag('empty'))) {
                $scene->add($last->tick, 3, 'тот лес выбили, зверя там больше нет.');
            }
        }
        foreach ($scene->own('myt_day') as $e) {
            $scene->add($e->tick, 3, "за сутки на заставе собрали с торговых людей мыта {$e->int('silver')} серебра.");
        }
        $noHire = $scene->own('no_hire');
        if ([] !== $noHire) {
            $e = $noHire[0];
            $scene->add($e->tick, 4, $scene->place($e->cell(), $e->tick).' людей больше не нашлось: кто хотел, уже нанялся до нас.');
        }
        $shy = $scene->own('shy_skip');
        if ([] !== $shy) {
            $e = $shy[0];
            $scene->add($e->tick, 5, $scene->place($e->cell(), $e->tick).' не пошли: там стояли '.$c->men($e->int('other')).', их больше нас.');
        }
        $empty = $scene->own('empty_wood');
        if ([] !== $empty) {
            $e = $empty[0];
            $place = $scene->place($e->cell(), $e->tick);
            $why = [] !== array_filter($empty, static fn (Entry $x): bool => $x->flag('others'))
                ? 'до нас тут кто-то промышлял — силки старые, следы свежие.'
                : 'зверь выбит.';
            $scene->add($e->tick, 5, 1 === \count($empty)
                ? "пришли на промысел {$place}, а зверя нет: {$why} Пошли искать другой лес."
                : "пришли на промысел {$place}, а зверя нет; обошли ещё ".(2 === \count($empty) ? 'два' : 'несколько')." леса рядом — то же: {$why}");
        }
        foreach ($scene->events as $e) {
            if ('sell' === $e->type && $scene->id === $e->band() && $e->number('furs') > 0) {
                $village = $c->game->world()->villageAt($e->cell());
                $market = true === $village?->isMarket();
                $text = 'продали '.Words::furs($e->number('furs')).' '.$c->places->village($e->cell())[2].($market ? ', на торгу,' : '')." за {$e->int('silver')} серебра.";
                if (!$market && $c->state->random->float() < 0.3) {
                    $text .= ' Здесь не торговое село, скупщик платит вполовину.';
                } elseif ($market && $e->number('price') < 0.7 * $balance->furPrice) {
                    $text .= ' '.$scene->pick('cheap', ['Скупщик платит мало: мехов нынче много.', 'Цену сбили, до нас тут уже продавали.']);
                }
                $scene->add($e->tick, 4, $text);
            }
            if ('hire' === $e->type && $scene->id === $e->band()) {
                $where = Terrain::Village === $c->places->terrain($e->cell()) ? $c->places->village($e->cell())[2] : 'в столице';
                $trait = (string) ($e->data['trait'] ?? '');
                $cost = $e->int('cost');
                $base = (int) $balance->hireCost;
                $scene->add($e->tick, 4, "{$where} нанялся {$e->string('name')}".('' !== $trait ? ", {$trait}" : '').match (true) {
                    $cost > $base && $cost === 2 * $base => ". Дали {$cost} серебра: одного в этот день тут уже наняли, второго пришлось переманивать.",
                    $cost > $base => ". Дали {$cost} серебра: охотников тут сегодня было мало.",
                    default => '.',
                });
            }
            if ('desert' === $e->type && $scene->id === $e->band()) {
                $names = $e->names();
                $k = \count($names);
                $scene->add($e->tick, 8, match (true) {
                    1 === $k => "{$names[0]} ушёл: платить было нечем.",
                    $k <= 3 => Words::join($names).' ушли: платить было нечем.',
                    default => 'платить было нечем, и ушли сразу '.(PhraseBook::COUNT_PEOPLE[$k] ?? (string) $k).'.',
                });
            }
        }
    }
}
