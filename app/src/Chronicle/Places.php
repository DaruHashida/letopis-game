<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Engine\Game;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

/**
 * Где это: места словами — от знакомых дружине деревень, окрестности, пути, чертёж.
 */
final class Places
{
    private const AROUND = ['W' => 'лес', 'S' => 'болото', 'M' => 'горы', 'R' => 'старая дорога'];
    private const SIDES = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
    private const ROUTE_TERRAIN = ['F' => 'полем', 'W' => 'лесом', 'S' => 'болотом', 'R' => 'по старой дороге'];
    private const ICONS = ['F' => '🟩', 'W' => '🌲', 'S' => '🟫', 'M' => '⛰', 'R' => '🟨', 'V' => '🏠', 'C' => '🏰'];
    private const LEGEND = '🚩 мы · 🏠 деревня · 🏰 столица · 🌲 лес · 🟩 поле · 🟫 болото · ⛰ горы · 🟨 старая дорога · 💀 гиблое место · ⬛ не бывали · ⬜ край земли. Север сверху.';
    private const SKETCH_RADIUS = 4;

    public function __construct(
        private readonly Game $game,
        private readonly History $history,
    ) {
    }

    /** @return array{string, string, string} деревня: как зовётся, родительный, «в …» */
    public function village(Cell $cell): array
    {
        $name = $this->game->world()->villageAt($cell)?->name() ?? throw new \LogicException(\sprintf('В %d,%d нет деревни.', $cell->x, $cell->y));
        [$genitive, $in] = PhraseBook::VILLAGES[$name] ?? throw new \LogicException("Нет падежей деревни {$name}.");

        return [$name, $genitive, $in];
    }

    public function terrain(Cell $cell): Terrain
    {
        return $this->game->world()->terrain($cell);
    }

    /** @return array<int, Terrain> клетки, что дружина знала к тику $tick, в том порядке, в каком узнавала */
    public function knownMap(int $bandId, int $tick): array
    {
        $map = [];
        foreach ($this->game->band($bandId)->knowledge()->learned() as $key => $at) {
            if ($at <= $tick) {
                $map[$key] = $this->terrain(Cell::fromKey($key));
            }
        }

        return $map;
    }

    /** @return list<Cell> */
    public function knownVillages(int $bandId, int $tick): array
    {
        $villages = [];
        foreach ($this->knownMap($bandId, $tick) as $key => $terrain) {
            if (Terrain::Village === $terrain) {
                $villages[] = Cell::fromKey($key);
            }
        }

        return $villages;
    }

    /** @return array<int, true> гиблые места, куда дружина попадала к тику $tick */
    public function knownDanger(int $bandId, int $tick): array
    {
        $cells = [];
        foreach ($this->history->ofBand($bandId) as $e) {
            if ('danger' === $e->type && $bandId === $e->band() && $e->tick <= $tick) {
                $cells[$e->cell()->key()] = true;
            }
        }

        return $cells;
    }

    /** @return array<int, true> леса, что дружина выбила к тику $tick */
    public function depleted(int $bandId, int $tick): array
    {
        $cells = [];
        foreach ($this->history->ofBand($bandId) as $e) {
            if ('hunt' === $e->type && $bandId === $e->band() && $e->flag('empty') && $e->tick <= $tick) {
                $cells[$e->cell()->key()] = true;
            }
        }

        return $cells;
    }

    /**
     * Место словами: деревня, стены столицы или «в лесу к северу от Каменки». Дружина называет место
     * по деревням, что знала к тику $tick; без дружины — по всем деревням мира.
     */
    public function place(Cell $cell, ?int $bandId = null, ?int $tick = null): string
    {
        $terrain = $this->terrain($cell);
        $known = null === $bandId ? null : $this->knownVillages($bandId, $tick ?? $this->game->balance()->seasonTicks());
        if (Terrain::Village === $terrain && (null === $known || self::contains($known, $cell))) {
            return $this->village($cell)[2];
        }
        if (Terrain::Capital === $terrain) {
            return 'у стен столицы';
        }
        $candidates = $known ?? array_map(static fn ($v): Cell => $v->cell(), $this->game->world()->villages());
        $nearest = null;
        foreach ($candidates as $village) {
            if ($village->cheb($cell) <= 6 && !$village->equals($cell)
                && (null === $nearest || $village->manh($cell) < $nearest->manh($cell))) {
                $nearest = $village;
            }
        }
        if (null === $nearest) {
            return PhraseBook::TERR_WILD[$terrain->value] ?? 'в глуши';
        }
        $side = Words::side($nearest, $cell);
        if (null === $side) {
            return $this->village($nearest)[2];
        }
        $near = $nearest->manh($cell) <= 2 ? 'недалеко ' : '';

        return \sprintf('%s %s%s от %s', PhraseBook::TERR_AT[$terrain->value], $near, PhraseBook::TO_SIDE[$side], $this->village($nearest)[1]);
    }

    /** Что вокруг на три клетки: «кругом лес», «к северу и западу болото». */
    public function around(int $bandId, int $tick, Cell $pos): string
    {
        $bySide = [];
        foreach ($this->knownMap($bandId, $tick) as $key => $terrain) {
            $cell = Cell::fromKey($key);
            if ($cell->equals($pos) || $cell->cheb($pos) > 3 || !isset(self::AROUND[$terrain->value])) {
                continue;
            }
            $side = Words::side($pos, $cell);
            if (null !== $side) {
                $bySide[$side][$terrain->value] = ($bySide[$side][$terrain->value] ?? 0) + 1;
            }
        }
        $dominant = [];
        foreach (self::SIDES as $side) {
            if (isset($bySide[$side])) {
                [$terrain, $count] = self::mostCommon($bySide[$side])[0];
                if ($count >= 2 || 'M' === $terrain || 'R' === $terrain) {
                    $dominant[$side] = $terrain;
                }
            }
        }
        $counts = array_count_values($dominant);
        $parts = [];
        foreach (self::mostCommon($counts) as [$terrain, $count]) {
            if ($count >= 4) {
                $parts[] = 'R' === $terrain ? 'во все стороны расходятся старые дороги' : 'кругом '.self::AROUND[$terrain];
            }
        }
        $grouped = [];
        foreach ($dominant as $side => $terrain) {
            if ($counts[$terrain] < 4) {
                $grouped[$terrain][] = $side;
            }
        }
        foreach ($grouped as $terrain => $sides) {
            $words = array_map(static fn (string $side): string => str_replace('к ', '', PhraseBook::TO_SIDE[$side]), \array_slice($sides, 0, 2));
            $parts[] = 'к '.implode(' и ', $words).' '.self::AROUND[$terrain];
        }

        return implode(', ', \array_slice($parts, 0, 3));
    }

    /** @return list<string> стороны, куда дальше трёх клеток почти не ходили: «север», «юг»… */
    public function unexplored(int $bandId, int $tick, Cell $pos): array
    {
        $map = $this->knownMap($bandId, $tick);
        $size = $this->game->world()->size();
        $out = [];
        foreach (['север' => [0, -1], 'юг' => [0, 1], 'запад' => [-1, 0], 'восток' => [1, 0]] as $name => [$dx, $dy]) {
            $known = 0;
            $edge = true;
            for ($k = 3; $k < 9; ++$k) {
                $x = $pos->x + $dx * $k;
                $y = $pos->y + $dy * $k;
                if ($x < 0 || $x >= $size || $y < 0 || $y >= $size) {
                    break;
                }
                $edge = false;
                if (isset($map[(new Cell($x, $y))->key()])) {
                    ++$known;
                }
            }
            if (!$edge && $known <= 1) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /**
     * Кратчайшие пути по знакомой карте в обход гиблых мест.
     *
     * @return array{array<int, int>, array<int, int>, array<int, Terrain>} цена до клетки, откуда пришли, карта
     */
    public function paths(int $bandId, int $tick, Cell $start): array
    {
        $map = $this->knownMap($bandId, $tick);
        $bad = $this->knownDanger($bandId, $tick);
        $size = $this->game->world()->size();
        $dist = [$start->key() => 0];
        $prev = [];
        $queue = new \SplPriorityQueue();
        $queue->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $queue->insert([0, $start->key()], [0, -$start->x, -$start->y]);
        while (!$queue->isEmpty()) {
            /** @var array{int, int} $top */
            $top = $queue->extract();
            [$d, $key] = $top;
            if ($d > $dist[$key]) {
                continue;
            }
            foreach (Cell::fromKey($key)->neighbours4($size) as $next) {
                $nextKey = $next->key();
                $terrain = $map[$nextKey] ?? null;
                if (null === $terrain || Terrain::Mountains === $terrain || isset($bad[$nextKey])) {
                    continue;
                }
                $nd = $d + $terrain->baseMoveTime();
                if ($nd < ($dist[$nextKey] ?? \PHP_INT_MAX)) {
                    $dist[$nextKey] = $nd;
                    $prev[$nextKey] = $key;
                    $queue->insert([$nd, $nextKey], [-$nd, -$next->x, -$next->y]);
                }
            }
        }

        return [$dist, $prev, $map];
    }

    /**
     * Путь словами: «три часа на север лесом, потом полдня на восток полем — и Каменка».
     *
     * @param list<Cell>          $path
     * @param array<int, Terrain> $map
     */
    public function route(array $path, array $map, string $goal): ?string
    {
        $directions = ['0,-1' => 'на север', '0,1' => 'на юг', '1,0' => 'на восток', '-1,0' => 'на запад'];
        $segments = [];
        for ($i = 1, $n = \count($path); $i < $n; ++$i) {
            $direction = ($path[$i]->x - $path[$i - 1]->x).','.($path[$i]->y - $path[$i - 1]->y);
            $known = $map[$path[$i]->key()] ?? Terrain::Field;
            $terrain = \in_array($known, [Terrain::Village, Terrain::Capital], true) ? 'F' : $known->value;
            $cost = $known->baseMoveTime();
            $last = array_key_last($segments);
            if (null !== $last && $segments[$last]['direction'] === $direction) {
                $segments[$last]['cost'] += $cost;
                $segments[$last]['terrain'][$terrain] = ($segments[$last]['terrain'][$terrain] ?? 0) + $cost;
            } else {
                $segments[] = ['direction' => $direction, 'cost' => $cost, 'terrain' => [$terrain => $cost]];
            }
        }
        if (\count($segments) < 2) {
            return null;
        }
        $parts = [];
        foreach (\array_slice($segments, 0, 3) as $segment) {
            $terrain = self::mostCommon($segment['terrain'])[0][0];
            $parts[] = trim(Words::hours($segment['cost']).' '.$directions[$segment['direction']].' '.(self::ROUTE_TERRAIN[$terrain] ?? ''));
        }
        $text = implode(', потом ', $parts);
        if (\count($segments) > 3) {
            $text .= ', а дальше петлями';
        }

        return "{$text} — и {$goal}";
    }

    /** @return array{rows: list<string>, legend: string, names: list<string>} чертёж окрестностей девять на девять */
    public function sketch(int $bandId, int $tick, Cell $pos): array
    {
        $map = $this->knownMap($bandId, $tick);
        $bad = $this->knownDanger($bandId, $tick);
        $size = $this->game->world()->size();
        $r = self::SKETCH_RADIUS;
        $rows = [];
        for ($y = $pos->y - $r; $y <= $pos->y + $r; ++$y) {
            $row = '';
            for ($x = $pos->x - $r; $x <= $pos->x + $r; ++$x) {
                $key = $x >= 0 && $x < $size && $y >= 0 && $y < $size ? (new Cell($x, $y))->key() : null;
                $row .= match (true) {
                    null === $key => '⬜',
                    $x === $pos->x && $y === $pos->y => '🚩',
                    isset($bad[$key]) => '💀',
                    isset($map[$key]) => self::ICONS[$map[$key]->value],
                    default => '⬛',
                };
            }
            $rows[] = $row;
        }
        $names = [];
        foreach ($map as $key => $terrain) {
            $cell = Cell::fromKey($key);
            if (Terrain::Village === $terrain && $cell->cheb($pos) <= $r) {
                $names[] = $this->village($cell)[0].' — '.(PhraseBook::ON_SIDE[Words::side($pos, $cell) ?? ''] ?? 'здесь');
            }
        }

        return ['rows' => $rows, 'legend' => self::LEGEND, 'names' => $names];
    }

    /** @param list<Cell> $cells */
    public static function contains(array $cells, Cell $cell): bool
    {
        foreach ($cells as $c) {
            if ($c->equals($cell)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Как Counter.most_common: по убыванию, при равенстве — в порядке добавления.
     *
     * @template K of array-key
     *
     * @param array<K, int|float> $counts
     *
     * @return list<array{K, int|float}>
     */
    public static function mostCommon(array $counts): array
    {
        arsort($counts);
        $out = [];
        foreach ($counts as $key => $count) {
            $out[] = [$key, $count];
        }

        return $out;
    }
}
