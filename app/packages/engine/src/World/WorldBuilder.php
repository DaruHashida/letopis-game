<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Random\RandomSource;

/**
 * Шаги построения карты из правила 01. Порядок шагов задаёт WorldGenerator.
 */
final class WorldBuilder
{
    /** Площадь, на которую в балансе даны числа пятен леса, болот и кряжей. */
    private const REFERENCE_AREA = 324;

    private const VILLAGE_NAMES = [
        'Ольховка', 'Заречье', 'Липня', 'Медведково', 'Воронье', 'Горелово', 'Студенец', 'Каменка',
        'Глухово', 'Ржавец', 'Березник', 'Овражье', 'Кривцы', 'Дубки', 'Мшага', 'Ясенец',
        'Холмец', 'Сосновка', 'Боровичи', 'Перевоз', 'Лукино', 'Займище', 'Погорелец', 'Волочок',
    ];

    private readonly int $size;

    /** @var list<Cell> */
    private array $starts = [];

    private ?Cell $capital = null;

    /** @var list<Cell> */
    private array $villages = [];

    /** @var array<int, true> ключи клеток торговых сёл */
    private array $markets = [];

    /** @var list<Route> */
    private array $routes = [];

    /** @var array<int, DangerKind> */
    private array $dangers = [];

    /** @param non-empty-list<non-empty-list<Terrain>> $terrain */
    private function __construct(
        private readonly Balance $balance,
        private readonly RandomSource $random,
        private array $terrain,
    ) {
        $this->size = \count($terrain);
    }

    /** Шаг 1: все клетки — поле. */
    public static function onField(Balance $balance, RandomSource $random): self
    {
        if ($balance->mapSize < 1) {
            throw new \InvalidArgumentException('Карта не может быть пустой.');
        }

        return new self($balance, $random, array_fill(0, $balance->mapSize, array_fill(0, $balance->mapSize, Terrain::Field)));
    }

    /**
     * Начать с готового рельефа.
     *
     * @param non-empty-list<non-empty-list<Terrain>> $terrain
     */
    public static function onTerrain(Balance $balance, RandomSource $random, array $terrain): self
    {
        return new self($balance, $random, $terrain);
    }

    /** Шаг 2. */
    public function growForests(): self
    {
        return $this->growPatches(Terrain::Forest, $this->perArea($this->balance->forestsPerArea), $this->balance->forestGrowth);
    }

    /** Шаг 3: болото ложится и поверх леса. */
    public function growSwamps(): self
    {
        return $this->growPatches(Terrain::Swamp, $this->perArea($this->balance->swampsPerArea), $this->balance->swampGrowth);
    }

    /** Шаг 4. */
    public function raiseRidges(): self
    {
        $ridges = $this->perArea($this->balance->ridgesPerArea);
        for ($i = 0; $i < $ridges; ++$i) {
            $cell = $this->randomCell();
            [$dx, $dy] = $this->random->pick(Cell::allSteps());
            $length = $this->random->int($this->balance->ridgeLengthMin, $this->balance->ridgeLengthMax);
            for ($step = 0; $step < $length; ++$step) {
                if ($cell->isInside($this->size)) {
                    $this->put($cell, Terrain::Mountains);
                }
                // Бросок на изгиб делается всегда, а кривит он только прямые кряжи: так в прототипе.
                $bendX = $this->random->pick([-1, 0, 0, 1]);
                $bendY = $this->random->pick([-1, 0, 0, 1]);
                $cell = $cell->shifted($dx + (0 === $dx ? $bendX : 0), $dy + (0 === $dy ? $bendY : 0));
            }
        }

        return $this;
    }

    /**
     * Шаг 5.
     *
     * @throws WorldNotBuilt
     */
    public function placeStarts(): self
    {
        for ($attempt = 0; $attempt < $this->balance->startAttempts; ++$attempt) {
            if (\count($this->starts) === $this->balance->bandCount) {
                break;
            }
            $cell = $this->randomCell();
            if ($this->farFromAll($cell, $this->starts, $this->balance->startMinDistance)) {
                $this->starts[] = $cell;
            }
        }
        if (\count($this->starts) < $this->balance->bandCount) {
            throw new WorldNotBuilt('Не хватило места стартам дружин.');
        }
        foreach ($this->starts as $start) {
            $this->put($start, Terrain::Field);
        }

        return $this;
    }

    /**
     * Шаг 6.
     *
     * @throws WorldNotBuilt
     */
    public function placeCapital(): self
    {
        $min = $this->balance->capitalMinEdge;
        $max = $this->size - 1 - $min;
        for ($attempt = 0; $attempt < $this->balance->capitalAttempts; ++$attempt) {
            $x = $this->random->int($min, $max);
            $cell = new Cell($x, $this->random->int($min, $max));
            if (Terrain::Mountains !== $this->at($cell) && $this->farFromAll($cell, $this->starts, $this->balance->capitalMinStartDistance)) {
                $this->capital = $cell;
                $this->put($cell, Terrain::Capital);

                return $this;
            }
        }

        throw new WorldNotBuilt('Не нашлось места столице.');
    }

    /** Шаг 7. */
    public function placeVillages(): self
    {
        for ($attempt = 0; $attempt < $this->balance->villageAttempts; ++$attempt) {
            if (\count($this->villages) === $this->balance->villageCount) {
                break;
            }
            $cell = $this->randomCell();
            if ($this->suitsVillage($cell)) {
                $this->villages[] = $cell;
                $this->put($cell, Terrain::Village);
            }
        }

        return $this;
    }

    /** Шаг 8: торги разносятся по карте, недостающие добираются по порядку деревень. */
    public function chooseMarkets(): self
    {
        $chosen = [];
        foreach ($this->villagesInRandomOrder() as $village) {
            if (\count($chosen) >= $this->balance->marketCount) {
                break;
            }
            if ($this->farFromAll($village, $chosen, $this->balance->marketMinDistance)) {
                $chosen[] = $village;
            }
        }
        $this->markets = [];
        foreach ([...$chosen, ...$this->villages] as $village) {
            if (\count($this->markets) >= $this->balance->marketCount) {
                break;
            }
            $this->markets[$village->key()] = true;
        }

        return $this;
    }

    /** Шаг 9: дороги от разных деревень, на одну сторону света от столицы — одна. */
    public function layRoads(): self
    {
        $capital = $this->capital();
        $far = array_values(array_filter(
            $this->villages,
            fn (Cell $village): bool => $village->manh($capital) >= $this->balance->roadMinDistance,
        ));
        $usedSides = [];
        foreach ($this->random->shuffle($far) as $village) {
            if (\count($this->routes) >= $this->balance->roadCount) {
                break;
            }
            $side = Side::between($capital, $village);
            if (isset($usedSides[$side->value])) {
                continue;
            }
            $usedSides[$side->value] = true;
            $route = $this->traceRoute($village, $capital);
            $this->pave($route);
            $this->routes[] = $route;
        }

        return $this;
    }

    /** Шаг 10. */
    public function scatterDangers(): self
    {
        $candidates = [];
        foreach ($this->cells() as $cell) {
            if ([] !== DangerKind::forTerrain($this->at($cell)) && $this->awayFromStarts($cell)) {
                $candidates[] = $cell;
            }
        }
        $count = (int) ($this->balance->dangerShare * $this->size * $this->size);
        $chosen = [];
        foreach (\array_slice($this->random->shuffle($candidates), 0, $count) as $cell) {
            $chosen[$cell->key()] = $cell;
        }
        ksort($chosen);

        $this->dangers = [];
        foreach ($chosen as $key => $cell) {
            $kinds = DangerKind::forTerrain($this->at($cell));
            \assert([] !== $kinds);
            $this->dangers[$key] = $this->random->pick($kinds);
        }

        return $this;
    }

    /**
     * Шаг 11: от каждого старта до столицы есть путь без гор, перевалы не в счёт.
     *
     * @throws WorldNotBuilt
     */
    public function checkCapitalReachable(): self
    {
        $reached = $this->reachableFrom($this->capital());
        foreach ($this->starts as $start) {
            if (!isset($reached[$start->key()])) {
                throw new WorldNotBuilt('От одного из стартов до столицы нет пути.');
            }
        }

        return $this;
    }

    /** Шаг 12: полные леса — и карта готова. */
    public function build(): World
    {
        $forest = array_filter($this->cells(), fn (Cell $cell): bool => Terrain::Forest === $this->at($cell));
        $villages = [];
        foreach ($this->villages as $i => $cell) {
            $name = self::VILLAGE_NAMES[$i % \count(self::VILLAGE_NAMES)];
            $villages[] = new Village($cell, $name, isset($this->markets[$cell->key()]));
        }

        return new World(
            $this->terrain,
            $this->starts,
            new Capital($this->capital()),
            $villages,
            new RoadNetwork($this->routes, $this->capital()),
            $this->dangers,
            ForestStock::full($forest, $this->balance->forestStock),
        );
    }

    private function perArea(int $count): int
    {
        return intdiv($count * $this->size * $this->size, self::REFERENCE_AREA);
    }

    private function growPatches(Terrain $terrain, int $patches, int $growth): self
    {
        for ($i = 0; $i < $patches; ++$i) {
            $patch = [$this->randomCell()];
            for ($step = 0; $step < $growth; ++$step) {
                $from = $this->random->pick($patch);
                [$dx, $dy] = $this->random->pick(Cell::crossSteps());
                $cell = $from->shifted($dx, $dy);
                if ($cell->isInside($this->size)) {
                    // Клетка может попасть в пятно дважды — тогда от неё растут охотнее.
                    $patch[] = $cell;
                }
            }
            foreach ($patch as $cell) {
                $this->put($cell, $terrain);
            }
        }

        return $this;
    }

    private function suitsVillage(Cell $cell): bool
    {
        if (\in_array($this->at($cell), [Terrain::Mountains, Terrain::Capital], true)) {
            return false;
        }
        foreach ($this->starts as $start) {
            if ($start->equals($cell)) {
                return false;
            }
        }
        foreach ($this->villages as $village) {
            if ($village->cheb($cell) < $this->balance->villageMinDistance) {
                return false;
            }
        }

        return $cell->cheb($this->capital()) >= $this->balance->villageMinCapitalDistance;
    }

    /** @return list<Cell> каждой деревне — случайное число, и по возрастанию */
    private function villagesInRandomOrder(): array
    {
        $order = [];
        foreach ($this->villages as $village) {
            $order[] = [$this->random->float(), $village];
        }
        usort($order, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($order, 1);
    }

    private function traceRoute(Cell $from, Cell $capital): Route
    {
        $cells = [];
        $cell = $from;
        while (true) {
            $dx = $capital->x - $cell->x;
            $dy = $capital->y - $cell->y;
            $alongX = 0 !== $dx && (0 === $dy || $this->random->chance(abs($dx) / (abs($dx) + abs($dy))));
            $cell = $alongX ? $cell->shifted($dx <=> 0, 0) : $cell->shifted(0, $dy <=> 0);
            if ($cell->equals($capital)) {
                return new Route($from, $cells);
            }
            $cells[] = $cell;
        }
    }

    /** Мостит трассу; часть клеток остаётся заросшей, горы — перевалом. */
    private function pave(Route $route): void
    {
        foreach ($route->cells as $cell) {
            if (\in_array($this->at($cell), [Terrain::Village, Terrain::Capital, Terrain::Mountains], true)) {
                continue;
            }
            if (!$this->random->chance($this->balance->roadGap)) {
                $this->put($cell, Terrain::Road);
            }
        }
    }

    private function awayFromStarts(Cell $cell): bool
    {
        foreach ($this->starts as $start) {
            if ($start->cheb($cell) < $this->balance->dangerMinStartDistance) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, true> ключи клеток, куда можно дойти: поиск в ширину */
    private function reachableFrom(Cell $origin): array
    {
        $reached = [$origin->key() => true];
        /** @var \SplQueue<Cell> $queue */
        $queue = new \SplQueue();
        $queue->enqueue($origin);
        while (!$queue->isEmpty()) {
            foreach ($queue->dequeue()->neighbours4($this->size) as $cell) {
                if (!isset($reached[$cell->key()]) && $this->at($cell)->passable()) {
                    $reached[$cell->key()] = true;
                    $queue->enqueue($cell);
                }
            }
        }

        return $reached;
    }

    /** @param list<Cell> $others */
    private function farFromAll(Cell $cell, array $others, int $minSteps): bool
    {
        foreach ($others as $other) {
            if ($cell->manh($other) < $minSteps) {
                return false;
            }
        }

        return true;
    }

    private function randomCell(): Cell
    {
        $x = $this->random->int(0, $this->size - 1);

        return new Cell($x, $this->random->int(0, $this->size - 1));
    }

    /** @return list<Cell> построчно с севера на юг: в этом порядке перемешиваются гиблые места */
    private function cells(): array
    {
        $cells = [];
        for ($y = 0; $y < $this->size; ++$y) {
            for ($x = 0; $x < $this->size; ++$x) {
                $cells[] = new Cell($x, $y);
            }
        }

        return $cells;
    }

    private function capital(): Cell
    {
        return $this->capital ?? throw new \LogicException('Сначала нужно поставить столицу.');
    }

    private function at(Cell $cell): Terrain
    {
        return $this->terrain[$cell->y][$cell->x];
    }

    private function put(Cell $cell, Terrain $terrain): void
    {
        if (!isset($this->terrain[$cell->y][$cell->x])) {
            throw new \OutOfRangeException(\sprintf('Клетки (%d, %d) нет на карте.', $cell->x, $cell->y));
        }
        $this->terrain[$cell->y][$cell->x] = $terrain;
    }
}
