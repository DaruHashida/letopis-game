<?php

declare(strict_types=1);

namespace App\Chronicle;

use App\Chronicle\Narrator\BattleNarrator;
use App\Chronicle\Narrator\CapitalNarrator;
use App\Chronicle\Narrator\DangerNarrator;
use App\Chronicle\Narrator\EconomyNarrator;
use App\Chronicle\Narrator\EventNarrator;
use App\Chronicle\Narrator\IdleNarrator;
use App\Chronicle\Narrator\LossNarrator;
use App\Chronicle\Narrator\MeetingNarrator;
use App\Chronicle\Narrator\NewsNarrator;
use App\Chronicle\Narrator\PathNarrator;
use App\Chronicle\Narrator\WandererNarrator;
use Poka\Engine\Band\Band;
use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

/**
 * Донесение воеводы князю: заголовок, рассказ по времени, люди, обстановка. Шаблонный метод:
 * что добавить к обстановке и нужен ли чертёж, решает вид донесения.
 */
abstract class ReportBuilder
{
    /** Больше строк рассказ не вмещает: остаются самые весомые. */
    private const STORY_LINES = 8;
    private const HEAVY_WOUND = 50;
    private const LIGHT_WOUND = 80;

    /** @var list<EventNarrator> по порядку: от него зависят и рассказ, и случай летописца */
    private array $narrators;

    public function __construct(
        protected readonly Chronicle $chronicle,
        protected readonly Band $band,
    ) {
        $this->narrators = [
            new LossNarrator(),
            new CapitalNarrator(),
            new BattleNarrator(),
            new DangerNarrator(),
            new NewsNarrator(),
            new MeetingNarrator(),
            new PathNarrator(),
            new EconomyNarrator(),
            new WandererNarrator(),
            new IdleNarrator(),
        ];
    }

    /**
     * Донесение за время с прошлого выпуска; null — дружине нечего сказать: её не было или она ждёт сбора.
     *
     * @return ?array{title: string, story: list<string>, people: list<string>, info: list<string>, sketch: ?array{rows: list<string>, legend: string, names: list<string>}}
     */
    final public function build(int $from, int $to): ?array
    {
        $c = $this->chronicle;
        $id = $this->band->id();
        $events = array_values(array_filter($c->history->ofBand($id), static fn (Entry $e): bool => $e->tick >= $from && $e->tick < $to));
        $acts = $c->history->rows($id, $from, $to);
        if ([] === $acts || ([] === $events && [] === array_filter($acts, static fn (BandTrace $row): bool => [] !== $row->names))) {
            return null;
        }
        $scene = new ReportScene($c, $this->band, $from, $to, $events, $acts);
        foreach ($this->narrators as $narrator) {
            $narrator->tell($scene);
        }
        $story = $this->story($scene);
        $people = array_map(static fn ($p): array => [$p->name(), (int) $p->health()], $this->band->people());
        $lines = [];
        if ([] !== $people) {
            $lines = $this->wounds($people);
            $joke = (new JokePicker($c))->pick($scene, $people);
            array_push($lines, ...$this->mood($scene, $people, null === $joke));
            if (null !== $joke) {
                $lines[] = $joke;
            }
        }
        [$day, $hour] = Chronicle::clock($to);
        $info = [] === $people ? [] : $this->situation($scene, $people);
        $sketch = [] === $people ? null : $this->sketch($scene);
        $voevoda = $people[0][0] ?? null;

        return [
            'title' => PhraseBook::PART[$hour].' '.PhraseBook::ORD[$day - 1].' дня. '.(null === $voevoda ? 'Весть князю.' : "Пишет воевода {$voevoda}."),
            'story' => $story,
            'people' => $lines,
            'info' => $info,
            'sketch' => $sketch,
        ];
    }

    /**
     * Что добавить к обстановке; по умолчанию — ничего.
     *
     * @param list<array{string, int}>                                     $people
     * @param array{array<int, int>, array<int, int>, array<int, Terrain>} $paths
     *
     * @return list<string>
     */
    protected function more(ReportScene $scene, array $people, array $paths, bool $capitalKnown): array
    {
        return [];
    }

    /** Сколько мест назвать в «Знаем». */
    protected function landmarks(): int
    {
        return 3;
    }

    /** @return ?array{rows: list<string>, legend: string, names: list<string>} */
    protected function sketch(ReportScene $scene): ?array
    {
        return null;
    }

    protected function here(ReportScene $scene): Cell
    {
        return $this->chronicle->at($scene->id, $scene->to)->cell;
    }

    /**
     * Путь до клетки по найденным кратчайшим путям.
     *
     * @param array<int, int> $prev
     *
     * @return list<Cell>
     */
    protected static function path(array $prev, Cell $from, Cell $to): array
    {
        $path = [$to];
        $key = $to->key();
        while ($key !== $from->key()) {
            $key = $prev[$key];
            $path[] = Cell::fromKey($key);
        }

        return array_reverse($path);
    }

    /** @return list<string> */
    private function story(ReportScene $scene): array
    {
        $story = $scene->story;
        $end = null;
        foreach ($scene->events as $e) {
            if (\in_array($e->type, ['wiped', 'out'], true) && $scene->id === $e->band()) {
                $end = min($end ?? $e->tick, $e->tick);
            }
        }
        if (null !== $end) {
            // После гибели дружины ничего, кроме сбора новой, не бывает.
            $story = array_values(array_filter($story, static fn (array $x): bool => (($x[0] < $end || $x[1] >= 9) && $x[0] <= $end + 0.5) || str_contains($x[2], 'новую дружину')));
        }
        usort($story, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        if (\count($story) > self::STORY_LINES) {
            $keep = $story;
            usort($keep, static fn (array $a, array $b): int => $b[1] <=> $a[1]);
            $story = \array_slice($keep, 0, self::STORY_LINES);
            usort($story, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        }
        $text = [];
        $lastMark = null;
        foreach ($story as [$tick, , $fragment]) {
            $mark = Words::timeMarker(Chronicle::clock((int) floor($tick))[1]);
            if ($mark !== $lastMark && \count($story) > 1) {
                $text[] = Words::cap($mark).' '.$fragment;
                $lastMark = $mark;
            } else {
                $text[] = Words::cap($fragment);
            }
        }
        if ([] === $text) {
            $text[] = $scene->pick('quiet_r', ['Полдня прошли спокойно.', 'Ничего примечательного.', 'Тихо. Делаем, что велено.']);
        }

        return $text;
    }

    /**
     * @param non-empty-list<array{string, int}> $people
     *
     * @return list<string>
     */
    private function wounds(array $people): array
    {
        $heavy = [];
        $light = [];
        foreach ($people as [$name, $health]) {
            if ($health < self::HEAVY_WOUND) {
                $heavy[] = $name;
            } elseif ($health < self::LIGHT_WOUND) {
                $light[] = $name;
            }
        }
        $parts = [];
        if ([] !== $heavy) {
            $parts[] = 'тяжело — '.Words::join($heavy);
        }
        if ([] !== $light) {
            $parts[] = 'легко — '.Words::join($light);
        }

        return [] === $parts ? [] : ['Ранены: '.implode('; ', $parts).'.'];
    }

    /**
     * Настроение людей — коротко: горе, злость, радость, деньги, полные мешки или кто-то один из них.
     *
     * @param non-empty-list<array{string, int}> $people
     *
     * @return list<string>
     */
    private function mood(ReportScene $scene, array $people, bool $color): array
    {
        $c = $this->chronicle;
        $state = $c->state;
        $id = $scene->id;
        $balance = $c->game->balance();
        $deadNow = [];
        foreach ($scene->events as $e) {
            if ('danger' === $e->type && $id === $e->band()) {
                array_push($deadNow, ...$e->names());
            }
            if ('battle' === $e->type) {
                array_push($deadNow, ...$e->fallen($id));
            }
        }
        $deadDay = false;
        foreach ($c->history->ofBand($id) as $e) {
            if ($e->tick >= $scene->to - 48 && $e->tick < $scene->from
                && (('danger' === $e->type && $id === $e->band() && [] !== $e->names()) || ('battle' === $e->type && [] !== $e->fallen($id)))) {
                $deadDay = true;
            }
        }
        $won = false;
        $lost = false;
        foreach ($scene->events as $e) {
            if ('battle' === $e->type) {
                $won = $won || $id === $e->int('win');
                $lost = $lost || (\in_array($id, [$e->int('att'), $e->int('dfn')], true) && $id !== $e->int('win'));
            }
        }
        $n = \count($people);
        $furs = (int) $this->band->furs();
        $silver = (int) $this->band->silver();
        // Жребий — на человека, а не на имя: у тёзок приметы разные.
        $chosen = $state->random->pick(array_keys($people));
        $name = $people[$chosen][0];
        if (1 === $n) {
            return [] !== $deadNow || $lost || [] !== $scene->own('desert') ? ['Остался я один, княже. Жду твоего слова.'] : [];
        }
        if ([] !== $deadNow) {
            return [$scene->pick("mourn|{$id}", ['Помянули павших. Люди мрачные.', 'Люди мрачные, разговоров нет.'])];
        }
        if ($lost) {
            return [$scene->pick('lost', ['Люди злы после поражения.', "{$name} говорит, что надо было уходить."])];
        }
        if ($won) {
            return [$scene->pick('won', ['После победы люди повеселели.', 'Люди довольны добычей.'])];
        }
        if ($silver < $n * $balance->upkeep) {
            return [$scene->pick("poor|{$id}", ["{$name} спрашивает, чем будем платить.", 'Люди ропщут: платить нечем.', 'Жалованья ждать неоткуда, люди косятся на воеводу.'])];
        }
        if ($deadDay && $state->random->float() < 0.4) {
            return ['Люди ещё не отошли после потерь.'];
        }
        if ($furs >= 0.9 * $n * $balance->fursPerPerson) {
            return [$scene->pick("full|{$id}", ['Мешки полны, пора в деревню.', 'Мехов набрали почти под завязку.', 'Сани гружёные, пора к скупщику.'])];
        }
        if ($color && $state->random->float() < 0.4) {
            $line = $this->trait($scene, $people, $name, $this->band->people()[$chosen]->trait());
            if (null !== $line) {
                return [$line];
            }
        }

        return [];
    }

    /** @param non-empty-list<array{string, int}> $people */
    private function trait(ReportScene $scene, array $people, string $name, string $trait): ?string
    {
        $c = $this->chronicle;
        $now = $c->at($scene->id, $scene->to);
        $terrain = $c->places->terrain($now->cell);
        $wounded = [] !== array_filter($people, static fn (array $p): bool => $p[1] < self::LIGHT_WOUND);
        $pool = match ($trait) {
            'ворчун' => ["{$name} ворчит, что ходим без толку.", "{$name} ворчит на мороз."],
            'балагур' => ["{$name} весь вечер рассказывал у костра небылицы, люди смеялись."],
            'молчун' => ["{$name} за весь день не сказал ни слова."],
            'бывший лодочник' => ["{$name} говорит, что летом по реке дошли бы вдвое быстрее."],
            'охотник' => \in_array($terrain, [Terrain::Forest, Terrain::Field], true) ? ["{$name} добыл зайца, поели горячего."] : [],
            'хромой' => JokePicker::moving(Chronicle::label($now)) ? ["{$name} отстаёт, но не жалуется."] : [],
            'рыжий' => ["{$name} повздорил с товарищем из-за доли. Помирили."],
            'самый старый' => ["{$name} говорит, что такой зимы не помнит.", "{$name} вспоминает, что отец его ходил к столице по старым дорогам."],
            'совсем мальчишка' => ["{$name} впервые ушёл так далеко от дома."],
            'набожный' => ["{$name} вечером молился, и другие с ним."],
            'жадный до добычи' => ["{$name} всё спрашивает, когда будем делить добычу."],
            'осторожный' => ["{$name} просит не ходить по ночам."],
            'горячий' => ["{$name} рвался в драку с первыми встречными, еле удержали."],
            'знахарь' => $wounded ? ["{$name} перевязал раненых."] : ["{$name} сушит у костра травы."],
            'кузнец' => ["{$name} правил у костра топоры."],
            'грамотный' => ["Донесение пишет {$name}."],
            default => [],
        };
        $key = "color|{$scene->id}";
        $options = array_values(array_filter($pool, static fn (string $o): bool => !\in_array($o, $c->state->used[$key] ?? [], true)));
        if ([] === $options) {
            return null;
        }
        $line = $c->state->random->pick($options);
        $c->state->used[$key][] = $line;

        return $line;
    }

    /**
     * Обстановка: где мы, что знаем вокруг, люди и деньги; остальное добавляет вид донесения.
     *
     * @param non-empty-list<array{string, int}> $people
     *
     * @return list<string>
     */
    private function situation(ReportScene $scene, array $people): array
    {
        $c = $this->chronicle;
        $places = $c->places;
        $world = $c->game->world();
        $balance = $c->game->balance();
        $id = $scene->id;
        $to = $scene->to;
        $now = $c->at($id, $to);
        $pos = $now->cell;
        $terrain = $places->terrain($pos);
        $known = $places->knownVillages($id, $to);
        if (Terrain::Capital === $terrain && $c->holderAt($to) === $id) {
            $anchor = 'в столице';
        } else {
            $anchor = $places->place($pos, $id, $to);
            if (!str_contains($anchor, ' от ') && Terrain::Village !== $terrain && Terrain::Capital !== $terrain && [] !== $known) {
                $nearest = $known[0];
                foreach ($known as $village) {
                    if ($village->manh($pos) < $nearest->manh($pos)) {
                        $nearest = $village;
                    }
                }
                $side = Words::side($nearest, $pos);
                if (null !== $side) {
                    $anchor .= ', далеко '.PhraseBook::TO_SIDE[$side].' от '.$places->village($nearest)[1];
                }
            }
        }
        $around = $places->around($id, $to, $pos);
        $info = ["Где мы: {$anchor}".('' !== $around ? "; {$around}" : '').'. Сейчас '.Words::doing(Chronicle::label($now)).'.'];

        $paths = $places->paths($id, $to, $pos);
        [$dist, , $map] = $paths;
        $marks = [];
        $capitalAt = $c->capitalKnownAt($id);
        $capitalKnown = null !== $capitalAt && $capitalAt <= $to;
        $capital = $world->capital()->cell();
        if ($capitalKnown && !$pos->equals($capital)) {
            $marks[] = [-1, 'столица — '.$this->toward($pos, $capital).', '.$this->howFar($dist[$capital->key()] ?? null, $capital, $pos)];
        }
        foreach ($known as $village) {
            if ($village->equals($pos)) {
                continue;
            }
            $d = $dist[$village->key()] ?? null;
            $name = $places->village($village)[0].(true === $world->villageAt($village)?->isMarket() ? ' (торг)' : '');
            $marks[] = [$d ?? $village->manh($pos) * 11 + 500, "{$name} — ".$this->toward($pos, $village).', '.$this->howFar($d, $village, $pos)];
        }
        $depleted = $places->depleted($id, $to);
        $forest = null;
        foreach ($map as $key => $cellTerrain) {
            if (Terrain::Forest === $cellTerrain && !isset($depleted[$key]) && isset($dist[$key]) && $key !== $pos->key()
                && (null === $forest || $dist[$key] < $dist[$forest])) {
                $forest = $key;
            }
        }
        if (null !== $forest && Terrain::Forest !== $terrain) {
            $marks[] = [$dist[$forest], 'лес для промысла — '.$this->toward($pos, Cell::fromKey($forest)).', '.Words::hours($dist[$forest])];
        }
        usort($marks, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $lore = $capitalKnown ? [] : $this->lore($scene);
        if ([] !== $lore) {
            $info[] = 'Слова стариков о столице: '.implode('; ', $lore).'.';
        }
        $info[] = [] === $marks
            ? 'Ни одной деревни поблизости не знаем.'
            : 'Знаем: '.implode('; ', array_map(static fn (array $m): string => $m[1], \array_slice($marks, 0, $this->landmarks()))).'.';

        $n = \count($people);
        $furs = (int) $this->band->furs();
        $silver = (int) $this->band->silver();
        $nights = intdiv($silver, max(1, $n * (int) $balance->upkeep));
        $room = $n * (int) $balance->fursPerPerson - $furs;
        $pay = 0 === $nights ? 'на вечернее жалованье не хватает' : 'жалованья хватит на '.(PhraseBook::NUM[$nights] ?? (string) $nights).' '.Words::plural($nights, 'вечер', 'вечера', 'вечеров');
        $who = 1 === $n ? 'Остался я один' : 'Нас '.(PhraseBook::COUNT_PEOPLE[$n] ?? (string) $n);
        $info[] = "{$who}. Серебра {$silver}, {$pay}. Мехов {$furs}".($room > 0 ? ", унесём ещё {$room}." : ', больше не унесём.');

        return [...$info, ...$this->more($scene, $people, $paths, $capitalKnown)];
    }

    /** @return list<string> что сказали старики про столицу — в знакомых дружине деревнях */
    private function lore(ReportScene $scene): array
    {
        $c = $this->chronicle;
        $known = $c->places->knownVillages($scene->id, $scene->to);
        $heard = [];
        foreach ($c->history->between(0, $scene->to) as $e) {
            if (('ask' === $e->type && $scene->id === $e->band()) || 'hint' === $e->type) {
                $village = $e->cell('ask' === $e->type ? 'cell' : 'village');
                if (Places::contains($known, $village) && !isset($heard[$village->key()])) {
                    $heard[$village->key()] = $c->places->village($village)[2].' — '.PhraseBook::ON8[$e->string('side')].', '.PhraseBook::FAR[$e->string('far')];
                }
            }
        }

        return array_values($heard);
    }

    protected function toward(Cell $from, Cell $to): string
    {
        return PhraseBook::ON_SIDE[Words::side($from, $to) ?? ''] ?? 'рядом';
    }

    private function howFar(?int $cost, Cell $target, Cell $pos): string
    {
        return null !== $cost && 0 !== $cost ? Words::hours($cost) : 'напрямик '.Words::hours($target->manh($pos) * 11).', но дороги не знаем';
    }
}
