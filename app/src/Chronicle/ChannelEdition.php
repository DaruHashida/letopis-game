<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\World\Terrain;

/**
 * Выпуск общей летописи в канале — сухим летописным ладом: вести, дороги, торг, итог дня, слухи.
 */
final class ChannelEdition
{
    private const NEWS = 7;
    private const ROAD_PAUSE = 3;
    private const RUMOR_PAUSE = 6;
    private const EVENING = 20;

    public function __construct(private readonly Chronicle $chronicle)
    {
    }

    /**
     * @return array{title: string, news: list<string>, roads: list<string>, market: list<string>, rumors: list<string>, summary: list<string>}
     */
    public function build(int $from, int $to, int $hour): array
    {
        $c = $this->chronicle;
        // Объявление о столице назначено ровно на час выпуска — оно идёт в этот выпуск, а не в следующий.
        $events = array_values(array_filter(
            $c->history->entries(),
            static fn (Entry $e): bool => ($e->tick >= $from && $e->tick < $to && !('announce' === $e->type && $e->tick === $from && $from > 0))
                || ('announce' === $e->type && $e->tick === $to),
        ));
        $news = $this->news($events, $from, $to);
        $roads = $this->roads($to);
        [$market, $summary] = self::EVENING === $hour ? $this->evening($to) : [[], []];
        $rumors = $this->rumors($events, $to, \count($news));
        if ([] === $news && [] === $rumors && [] === $roads && self::EVENING !== $hour) {
            $news[] = $c->pick('quiet', ['Тихо. Дружины разошлись по лесам, вестей нет.', 'Громких вестей нет.', 'В земле тихо.', 'Ничего не было.']);
        }
        [$day] = Chronicle::clock($to);

        return [
            'title' => PhraseBook::PART[$hour].' '.PhraseBook::ORD[$day - 1].' дня.',
            'news' => $news,
            'roads' => $roads,
            'market' => $market,
            'rumors' => $rumors,
            'summary' => $summary,
        ];
    }

    /**
     * @param list<Entry> $events
     *
     * @return list<string>
     */
    private function news(array $events, int $from, int $to): array
    {
        $c = $this->chronicle;
        $capital = $c->game->world()->capital();
        $items = [];
        $storms = [];
        foreach ($events as $e) {
            if ('battle' === $e->type && 'storm' === $e->string('mode')) {
                $storms[] = $e->tick;
            }
        }
        foreach ($events as $e) {
            $t = $e->tick;
            switch ($e->type) {
                case 'announce':
                    $found = $capital->foundAt();
                    $items[] = [null !== $found && $found <= $t ? $found : $t, 10, "Люди {$this->of($e->int('band'))} нашли развалины забытой столицы — {$this->capitalWhere()}. Говорят, к ней ведут старые мощёные дороги."];
                    break;
                case 'capital_taken':
                    $taker = $e->int('band');
                    $from_ = $e->band('from');
                    if (null !== $from_ && \in_array($t, $storms, true)) {
                        break;
                    }
                    if (null !== $from_) {
                        $items[] = [$t, 9, "Люди {$this->of($taker)} выбили из столицы людей {$this->of($from_)}."];
                    } elseif ($capital->foundBy() !== $taker || $t > ($capital->foundAt() ?? 0) + 1) {
                        $items[] = [$t, 7, "Люди {$this->of($taker)} вошли в пустую столицу и встали в ней."];
                    }
                    break;
                case 'battle':
                    $items[] = $this->battle($e, $events);
                    break;
                case 'wiped':
                case 'out':
                    $item = $this->wiped($e, $events);
                    if (null !== $item) {
                        $items[] = $item;
                    }
                    break;
                case 'walls':
                    $items[] = [$t, 4, "люди {$this->of($e->int('band'))} подняли стены столицы на венец."];
                    break;
                case 'left_city':
                    $items[] = [$t, 7, "люди {$this->of($e->int('band'))} оставили столицу: в городе голод, раненым там не выжить."];
                    break;
                case 'starved':
                    $item = $this->starved($e, $events);
                    if (null !== $item) {
                        $items[] = $item;
                    }
                    break;
                case 'respawn':
                    $items[] = [$t, 2, 'князь '.$c->game->band($e->int('band'))->prince().' собрал новую дружину.'];
                    break;
                case 'hint':
                    $items[] = [$t, 9, 'на торгу '.$c->places->village($e->cell('village'))[2].' старики говорят: забытая столица — '.PhraseBook::ON8[$e->string('side')].' от их села, '.PhraseBook::FAR[$e->string('far')].'.'];
                    break;
                case 'walls_burned':
                    $items[] = [$t, 5, $c->pick('sapped', ['осаждающие подпалили стену столицы, верхний венец сгорел.', 'под стену столицы натаскали хворосту и смолы: верхний венец сгорел.'])];
                    break;
                case 'tyn':
                    $items[] = [$t, 5, "люди {$this->of($e->int('band'))} обнесли столицу тыном."];
                    break;
                case 'blockade':
                    $items[] = [$t, 6, $e->flag('on') ? 'дороги к столице перекрыты заставами: обозы не идут, в городе голод.' : 'дороги к столице снова открыты, обозы пошли.'];
                    break;
                case 'danger':
                    if (\count($e->names()) >= 2) {
                        $items[] = [$t, 4, $c->places->place($e->cell())." погибли люди {$this->of($e->int('band'))}: {$c->dangerName($e->cell())}."];
                    }
                    break;
            }
        }
        foreach ($c->game->bands() as $band) {
            $id = $band->id();
            $sieging = array_filter($c->history->rows($id, $from, $to), static fn ($row): bool => 'осаждает столицу' === $row->activity->value);
            $before = array_filter($c->history->rows($id, $from - 72, $from), static fn ($row): bool => 'осаждает столицу' === $row->activity->value);
            if ([] !== $sieging && [] === $before) {
                $items[] = [min(array_map(static fn ($row): int => $row->tick, $sieging)), 7, "под стенами столицы встали люди {$this->of($id)}."];
            }
        }
        $taken = array_values(array_filter($events, static fn (Entry $e): bool => 'capital_taken' === $e->type));
        if (\count($taken) >= 3) {
            $items = array_values(array_filter($items, static fn (array $x): bool => !str_contains($x[2], 'из столицы людей') && !str_contains($x[2], 'вошли в пустую столицу')));
            $holders = [];
            foreach ($taken as $e) {
                $name = $this->of($e->int('band'));
                if ([] === $holders || $holders[array_key_last($holders)] !== $name) {
                    $holders[] = $name;
                }
            }
            $last = array_pop($holders);
            $items[] = [$taken[array_key_last($taken)]->tick, 9, [] === $holders
                ? "люди {$last} то оставляли столицу, то снова занимали её."
                : 'столица переходила из рук в руки: побывала у людей '.Words::join($holders).", а теперь в ней люди {$last}."];
        }
        $walls = array_values(array_filter($items, static fn (array $x): bool => str_contains($x[2], 'подняли стены столицы')));
        if (\count($walls) > 1) {
            $earlier = \array_slice($walls, 0, -1);
            $items = array_values(array_filter($items, static fn (array $x): bool => !\in_array($x, $earlier, true)));
        }
        $remark = $this->remark($events);
        if (null !== $remark) {
            $items[] = $remark;
        }
        $top = $items;
        usort($top, static fn (array $a, array $b): int => $b[1] <=> $a[1]);
        $top = \array_slice($top, 0, self::NEWS);
        usort($top, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $news = [];
        $lastPeriod = null;
        foreach ($top as [$tick, , $text]) {
            $period = Chronicle::period($tick);
            $news[] = $period !== $lastPeriod ? $period.' '.Words::decap($text) : Words::cap($text);
            $lastPeriod = $period;
        }

        return $news;
    }

    /**
     * @param list<Entry> $events
     *
     * @return array{int, int, string}
     */
    private function battle(Entry $e, array $events): array
    {
        $c = $this->chronicle;
        $t = $e->tick;
        $att = $e->int('att');
        $dfn = $e->int('dfn');
        $win = $e->int('win');
        $dead = Words::fallen(array_sum(array_map(\count(...), $e->allFallen())));
        foreach ($events as $x) {
            if (\in_array($x->type, ['wiped', 'out'], true) && $x->tick === $t && null !== $x->band('by')) {
                $dead .= " Дружины {$this->of($x->int('band'))} больше нет.";
            }
        }
        $place = $c->places->place($e->cell());
        if ($e->int('glory') >= 30) {
            $dead .= ' Слава побеждённых перешла к победителям.';
        }

        return match ($e->string('mode')) {
            'ambush' => [$t, 6, ($win === $att
                ? "{$place} кто-то из засады перехватил людей {$this->of($dfn)}. Кто — неизвестно."
                : "{$place} чья-то засада напала на людей {$this->of($dfn)}, но была бита.").$dead],
            'storm' => [$t, 8, "люди {$this->of($att)} ходили на приступ столицы, которую держали люди {$this->of($dfn)}. ".($win === $att ? 'Город взят.' : 'Приступ отбит.').$dead],
            'sortie' => [$t, 6, "люди {$this->of($att)} вышли из столицы на людей {$this->of($dfn)}, стоявших под стенами. ".($win === $att ? 'Осаждавших отогнали.' : 'Вылазку отбили.').$dead],
            default => [$t, 5, "{$place} сошлись люди {$this->of($att)} и {$this->of($dfn)}. Верх взяли люди {$this->of($win)}.".$dead],
        };
    }

    /**
     * @param list<Entry> $events
     *
     * @return ?array{int, int, string}
     */
    private function wiped(Entry $e, array $events): ?array
    {
        $t = $e->tick;
        $band = $e->int('band');
        $by = $e->band('by');
        if (null !== $by && [] !== array_filter($events, static fn (Entry $x): bool => $x->tick === $t && 'battle' === $x->type)) {
            return null;
        }
        $why = match ($e->string('why')) {
            'распалась' => 'люди разошлись без жалованья',
            'вымерла' => [] !== array_filter($events, static fn (Entry $x): bool => $x->tick === $t && 'starved' === $x->type && $band === $x->band() && 'голод' === $x->string('why'))
                ? 'последние люди умерли от голода в столице'
                : 'последние люди замёрзли под стенами столицы',
            default => null === $by ? 'она сгинула в глуши' : "её разбили люди {$this->of($by)}",
        };
        $out = 'out' === $e->type ? ' Князь '.$this->chronicle->game->band($band)->prince().' больше не собирает людей.' : '';

        return [$t, 8, "не стало дружины {$this->of($band)}: {$why}.{$out}"];
    }

    /**
     * За выпуск — одна строка на дружину и причину; вымерли все — скажет строка о разгроме.
     *
     * @param list<Entry> $events
     *
     * @return ?array{int, int, string}
     */
    private function starved(Entry $e, array $events): ?array
    {
        $band = $e->int('band');
        $why = $e->string('why');
        $wipedAt = static fn (int $tick): bool => [] !== array_filter($events, static fn (Entry $x): bool => $x->tick === $tick && \in_array($x->type, ['wiped', 'out'], true) && $band === $x->band());
        if ($wipedAt($e->tick)) {
            return null;
        }
        $same = array_values(array_filter($events, static fn (Entry $x): bool => 'starved' === $x->type && $band === $x->band() && $why === $x->string('why')));
        if ([] !== array_filter($same, static fn (Entry $x): bool => $x->tick < $e->tick)) {
            return null;
        }
        $names = [];
        foreach ($same as $x) {
            if (!$wipedAt($x->tick)) {
                array_push($names, ...$x->names());
            }
        }
        $one = 1 === \count($names);
        $where = 'голод' === $why ? 'в столице от голода' : 'в стане под столицей от холода';

        return [$e->tick, 5, $where.' '.($one ? 'умер' : 'умерли').' '.($one ? $names[0] : Words::join($names))." из людей {$this->of($band)}."];
    }

    /**
     * Знамение или сухое замечание летописца — редко, и одно и то же не повторяется.
     *
     * @param list<Entry> $events
     *
     * @return ?array{int, int, string}
     */
    private function remark(array $events): ?array
    {
        $c = $this->chronicle;
        $random = $c->state->random;
        $remarks = [];
        foreach ($events as $e) {
            if ('capital_taken' === $e->type && null !== $e->band('from') && $random->float() < 0.35) {
                $remarks[] = [$e->tick, 3, $c->pick('sign', ['той ночью над столицей стояло красное зарево.', 'говорят, в тот день вороны кружили над городом с утра до вечера.', 'в ту ночь видели на небе звезду с хвостом.'])];
            }
            if (\in_array($e->type, ['wiped', 'out'], true) && 'распалась' === $e->string('why') && $random->float() < 0.5) {
                $remarks[] = [$e->tick, 3, 'летописец замечает: без жалованья и верные уходят.'];
            }
            if ('battle' === $e->type && $e->int('win') !== $e->int('dfn') && $random->float() < 0.5 && $this->tookTolls($e->int('dfn'), $e->tick)) {
                $remarks[] = [$e->tick, 3, 'летописец замечает: кто брал плату с проходящих, тот и сам заплатил.'];
            }
        }
        $used = $c->state->used['remark_once'] ?? [];
        foreach ($remarks as $remark) {
            if (!\in_array($remark[2], $used, true)) {
                $c->state->used['remark_once'][] = $remark[2];

                return $remark;
            }
        }

        return null;
    }

    /** Брала ли дружина плату с проходящих в двое суток до тика $tick. */
    private function tookTolls(int $bandId, int $tick): bool
    {
        foreach ($this->chronicle->history->between($tick - 288, $tick) as $e) {
            if ('toll' === $e->type && $bandId === $e->int('to')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> где неспокойно за последние сутки — три самых шумных места */
    private function roads(int $to): array
    {
        $c = $this->chronicle;
        $state = $c->state;
        $hot = [];
        foreach ($c->history->between($to - $c->game->balance()->ticksPerDay, $to) as $e) {
            $where = match (true) {
                'battle' === $e->type && 'ambush' === $e->string('mode') => [$c->places->place($e->cell()), 'засада'],
                'toll' === $e->type && 'пошлина' === $e->string('kind') => [$c->places->place($c->tollCell($e)), 'застава'],
                'myt_day' === $e->type => [$c->places->place($e->cell()), 'мыт'],
                'danger' === $e->type && [] !== $e->names() => [$c->places->place($e->cell()), 'гибель'],
                default => null,
            };
            if (null !== $where) {
                $hot[$where[0]][$where[1]] = ($hot[$where[0]][$where[1]] ?? 0) + 1;
            }
        }
        uasort($hot, static fn (array $a, array $b): int => array_sum($b) <=> array_sum($a));
        $roads = [];
        foreach (\array_slice($hot, 0, 3, true) as $place => $what) {
            $parts = [];
            if (isset($what['засада'])) {
                $parts[] = 'перехватывают проходящих';
            }
            if (isset($what['застава'])) {
                $parts[] = 'берут плату за проход';
            }
            if (isset($what['мыт']) && !isset($what['застава'])) {
                $parts[] = 'стоит застава, берут мыт с торговых людей';
            }
            if (isset($what['гибель'])) {
                $parts[] = 'гибнут люди';
            }
            $line = Words::cap((string) $place).' '.Words::join($parts).'.';
            if ($state->editions - ($state->rumorsUsed["road|{$line}"] ?? -99) >= self::ROAD_PAUSE) {
                $roads[] = $line;
                $state->rumorsUsed["road|{$line}"] = $state->editions + 1;
            }
        }

        return $roads;
    }

    /**
     * Вечером: торг за день и итог — кто держит столицу, слава, кто выбыл.
     *
     * @return array{list<string>, list<string>}
     */
    private function evening(int $to): array
    {
        $c = $this->chronicle;
        $game = $c->game;
        $world = $game->world();
        $balance = $game->balance();
        $places = $c->places;
        $sold = [];
        $hires = [];
        foreach ($c->history->between($to - 138, $to) as $e) {
            if ('sell' === $e->type) {
                $key = $e->cell()->key();
                $sold[$key] = ($sold[$key] ?? 0) + $e->number('furs');
            }
            if ('hire' === $e->type && Terrain::Village === $places->terrain($e->cell())) {
                $key = $e->cell()->key();
                $hires[$key] = ($hires[$key] ?? 0) + 1;
            }
        }
        $market = [];
        if ([] !== $sold) {
            $top = \array_slice(Places::mostCommon($sold), 0, 3);
            $market[] = 'Меха продавали: '.implode(', ', array_map(static function (array $x) use ($places, $world): string {
                $cell = Cell::fromKey($x[0]);

                return $places->village($cell)[2].(true === $world->villageAt($cell)?->isMarket() ? ' на торгу' : '').' — '.Words::furs($x[1]);
            }, $top)).'.';
            $prices = new Market($balance);
            $cheap = [];
            foreach ($top as [$key]) {
                $village = $world->villageAt(Cell::fromKey($key)) ?? throw new \LogicException('Продавали не в деревне.');
                $base = $balance->furPrice * ($village->isMarket() ? 1 : $balance->villagePriceShare);
                if ($prices->price($village) < 0.7 * $base) {
                    $cheap[] = $places->village($village->cell())[2];
                }
            }
            if ([] !== $cheap) {
                $market[] = Words::cap(Words::join($cheap)).' цену сбили.';
            }
        }
        if ([] !== $hires) {
            $market[] = 'Людей нанимали '.implode(', ', array_map(static fn (array $x): string => $places->village(Cell::fromKey($x[0]))[2], \array_slice(Places::mostCommon($hires), 0, 3))).'.';
        }
        $summary = [];
        $state = $c->state;
        $holder = $c->holderAt($to);
        $announced = [] !== array_filter($c->history->entries(), static fn (Entry $e): bool => 'announce' === $e->type && $e->tick <= $to);
        if ($announced) {
            $besiegers = array_values(array_filter(array_map(static fn ($b): int => $b->id(), $game->bands()), static fn (int $id): bool => 'осаждает столицу' === $c->at($id, $to)->activity->value));
            $news = ($holder ?? '-').'|'.implode(',', $besiegers);
            if ($news !== $state->capitalNews) {
                $state->capitalNews = $news;
                $line = null === $holder ? 'Столица стоит пустая.' : "Столицу держат люди {$this->of($holder)}.";
                if ([] !== $besiegers) {
                    $line .= ' Под стенами стоят люди '.Words::join(array_map($this->of(...), $besiegers)).'.';
                }
                $summary[] = $line;
            }
            $glory = [];
            foreach ($game->bands() as $band) {
                $glory[] = [$band->glory()->total(), $band->prince()];
            }
            usort($glory, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
            $glory = \array_slice(array_values(array_filter($glory, static fn (array $g): bool => $g[0] > 0)), 0, 3);
            if ([] !== $glory) {
                $summary[] = 'Слава: '.implode(', ', array_map(static fn (array $g): string => "{$g[1]} — {$g[0]}", $glory)).'.';
            }
        }
        $outs = [];
        $alive = 0;
        foreach ($game->bands() as $band) {
            if ([] !== array_filter($c->history->ofBand($band->id()), static fn (Entry $e): bool => 'out' === $e->type && $band->id() === $e->band() && $e->tick < $to)) {
                $outs[] = $band->prince();
            }
            if (!$band->isEmpty() && (int) $band->averageHealth() > 0) {
                ++$alive;
            }
        }
        if (\count($outs) !== $state->outs) {
            $state->outs = \count($outs);
            $all = \count($game->bands());
            $summary[] = "В строю {$alive} ".Words::plural($alive, 'дружина', 'дружины', 'дружин')." из {$all}; выбыли: ".Words::join($outs).'.';
        }

        return [$market, $summary];
    }

    /**
     * @param list<Entry> $events
     *
     * @return list<string>
     */
    private function rumors(array $events, int $to, int $newsCount): array
    {
        $c = $this->chronicle;
        $state = $c->state;
        $random = $state->random;
        $world = $c->game->world();
        $places = $c->places;
        $rumors = [];
        foreach ($c->game->bands() as $band) {
            $row = $c->at($band->id(), $to);
            $n = \count($row->names);
            if ($n >= 6 && Terrain::Capital !== $places->terrain($row->cell) && str_contains($places->place($row->cell), ' от ')) {
                $n += (int) $random->pick([-1, 0, 1, 2]);
                if ($state->editions - ($state->rumorsUsed["bandrum|{$band->id()}"] ?? -99) >= self::RUMOR_PAUSE) {
                    $rumors[] = ['band', 'Говорят, '.$places->place($row->cell)." видели большую дружину, человек {$n}. Чья — не сказали.", $band->id()];
                }
            }
        }
        $deaths = [];
        foreach ($c->history->between(0, $to) as $e) {
            if ('danger' === $e->type) {
                $village = $this->villageNear($e->cell());
                if (null !== $village) {
                    $deaths[$village->key()] = ($deaths[$village->key()] ?? 0) + 1;
                }
            }
        }
        $fresh = [];
        foreach ($events as $e) {
            if ('danger' === $e->type) {
                $village = $this->villageNear($e->cell());
                if (null !== $village) {
                    $fresh[$village->key()] = true;
                }
            }
        }
        foreach ($deaths as $key => $count) {
            if ($count >= 3 && isset($fresh[$key])) {
                $rumors[] = ['lost', 'Около '.$places->village(Cell::fromKey($key))[1].' пропадают люди. Места там гиблые.', null];
            }
        }
        if ([] !== array_filter($events, static fn (Entry $e): bool => 'intercept' === $e->type)) {
            $rumors[] = ['icpt', 'Говорят, на старых дорогах к столице перехватывают обозы с данью.', null];
        }
        foreach ($events as $e) {
            if ('danger' === $e->type && 1 === \count($e->names())) {
                $rumors[] = ['lost2', Words::cap($places->place($e->cell())).' нашли брошенные сани. Говорят, там '.$c->dangerName($e->cell()).'.', null];
            }
        }
        $announced = [] !== array_filter($c->history->entries(), static fn (Entry $e): bool => 'announce' === $e->type && $e->tick <= $to);
        if (!$announced) {
            $roads = $this->roadCells();
            if ([] !== $roads && $random->float() < 0.3) {
                $road = $random->pick($roads);
                $village = null;
                foreach ($world->villages() as $v) {
                    if (null === $village || $v->cell()->manh($road) < $village->cell()->manh($road)) {
                        $village = $v;
                    }
                }
                if (null !== $village) {
                    $rumors[] = ['road', 'Старики '.$places->village($village->cell())[2].' рассказывают, что их деды ходили к столице по мощёной дороге.', null];
                }
            }
        }
        ++$state->editions;
        $rumors = array_values(array_filter($rumors, static fn (array $r): bool => !isset($state->rumorsUsed[$r[1]]) || $state->editions - $state->rumorsUsed[$r[1]] >= self::RUMOR_PAUSE));
        $rumors = $random->shuffle($rumors);
        $out = [];
        $kinds = [];
        foreach ($rumors as [$kind, $text, $bandId]) {
            if (isset($kinds[$kind]) || \count($out) >= ($newsCount < 2 ? 2 : 1)) {
                continue;
            }
            $kinds[$kind] = true;
            $out[] = $text;
            $state->rumorsUsed[$text] = $state->editions;
            if ('band' === $kind) {
                $state->rumorsUsed["bandrum|{$bandId}"] = $state->editions;
            }
        }

        return $out;
    }

    /** Ближняя деревня не дальше четырёх клеток. */
    private function villageNear(Cell $cell): ?Cell
    {
        $nearest = null;
        foreach ($this->chronicle->game->world()->villages() as $village) {
            $v = $village->cell();
            if ($v->cheb($cell) <= 4 && (null === $nearest || $v->manh($cell) < $nearest->manh($cell))) {
                $nearest = $v;
            }
        }

        return $nearest;
    }

    /** @return list<Cell> клетки старых дорог, по x, потом по y */
    private function roadCells(): array
    {
        $world = $this->chronicle->game->world();
        $cells = [];
        for ($x = 0; $x < $world->size(); ++$x) {
            for ($y = 0; $y < $world->size(); ++$y) {
                $cell = new Cell($x, $y);
                if (Terrain::Road === $world->terrain($cell)) {
                    $cells[] = $cell;
                }
            }
        }

        return $cells;
    }

    /** Где столица — от ближней к ней деревни. */
    private function capitalWhere(): string
    {
        $world = $this->chronicle->game->world();
        $capital = $world->capital()->cell();
        $nearest = null;
        foreach ($world->villages() as $village) {
            if (null === $nearest || $village->cell()->manh($capital) < $nearest->manh($capital)) {
                $nearest = $village->cell();
            }
        }
        if (null === $nearest) {
            throw new \LogicException('В мире нет деревень.');
        }
        $genitive = $this->chronicle->places->village($nearest)[1];
        $side = Words::side($nearest, $capital);

        return null === $side ? "у {$genitive}" : PhraseBook::TO_SIDE[$side]." от {$genitive}";
    }

    private function of(int $bandId): string
    {
        return $this->chronicle->genitive($bandId);
    }
}
