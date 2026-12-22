<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\World\DistanceBand;
use Poka\Engine\World\Terrain;

/**
 * Общие приёмы ботов из правила 23: ремесло, поиск столицы, засадный план; и первый наказ игрока из ТЗ.
 */
final readonly class BotKit
{
    /** Шагов по кресту от середины карты, дальше которых разведка идёт к середине. */
    private const NEAR_MIDDLE = 4;
    private const SELL_FIRST_SHARE = 0.6;
    private const FUR_FLOOR = 15.0;
    private const STEP_COST = 2.5;
    private const ASK_RADIUS = 6;
    private const BROKE_DAYS = 1.5;
    private const ROAD_SPOT_MIN = 2;
    private const ROAD_SPOT_MAX = 4;

    /** @return list<OrderStep> */
    public function hold(): array
    {
        return [new OrderStep(StepTarget::capital(), Action::Hold, Deadline::Morning)];
    }

    /**
     * Взять город; не вышло — промысел и торг, чтобы не сидеть под стенами без жалованья.
     *
     * @return list<OrderStep>
     */
    public function take(BandView $me, RandomSource $rng): array
    {
        return [new OrderStep(StepTarget::capital(), Action::Take), ...\array_slice($this->economy($me, $rng), 0, 2)];
    }

    public function holds(BandView $me, PublicInfo $info): bool
    {
        return $info->holderId === $me->id();
    }

    public function otherHolds(BandView $me, PublicInfo $info): bool
    {
        return null !== $me->capital() && null !== $info->holderId && $info->holderId !== $me->id();
    }

    public function broke(BandView $me): bool
    {
        return $me->silver() < $me->size() * $me->balance()->upkeep * self::BROKE_DAYS;
    }

    /** @return list<OrderStep> */
    public function explore(BandView $me, RandomSource $rng): array
    {
        return [new OrderStep(StepTarget::side($this->away($me, $rng)), Action::Explore, Deadline::Evening)];
    }

    /**
     * Ремесло: промысел и торг, а пока столица не найдена — расспросы и поиски по ночам.
     *
     * @return list<OrderStep>
     */
    public function economy(BandView $me, RandomSource $rng, bool $hire = true, int $count = 2): array
    {
        $balance = $me->balance();
        $forest = $this->nearest($me, $this->forests($me));
        $village = $this->bestVillage($me);
        if (null === $forest || null === $village) {
            return $this->explore($me, $rng);
        }
        $sell = $hire && $me->size() < $balance->maxPeople
            ? new OrderStep(StepTarget::place($village), Action::SellAndHire, count: $count)
            : new OrderStep(StepTarget::place($village), Action::Sell);
        $hunt = new OrderStep(StepTarget::place($forest), Action::Hunt);
        $first = $me->furs() >= self::SELL_FIRST_SHARE * $me->capacity() ? [$sell, $hunt] : [$hunt, $sell];
        if (null === $me->capital() && $me->day() >= 2) {
            if (!$me->heardWords($village) && $me->silver() >= $balance->askCost + $me->size() * $balance->upkeep) {
                return [...$first, new OrderStep(StepTarget::place($village), Action::Ask)];
            }
            if ($me->day() >= 3) {
                $guess = $this->estimate($me);
                if (null !== $guess) {
                    return [...$first, new OrderStep(StepTarget::side(Side::between($village, $guess)), Action::Explore, Deadline::Morning)];
                }
                if ($me->knowsRoad()) {
                    return [...$first, new OrderStep(StepTarget::road(), Action::Go, Deadline::Morning)];
                }
            }
        }

        return [...$first, new OrderStep(StepTarget::place($forest), Action::Hunt, Deadline::Morning)];
    }

    /** Расспросить стариков ближней нерасспрошенной деревни, если на расспросы есть серебро сверх жалованья. */
    public function ask(BandView $me): ?OrderStep
    {
        $balance = $me->balance();
        $unasked = array_values(array_filter(
            $this->villages($me),
            static fn (Cell $village): bool => !$me->heardWords($village) && $village->manh($me->pos()) <= self::ASK_RADIUS,
        ));
        $nearest = $this->nearest($me, $unasked);

        return null !== $nearest && $me->silver() >= $balance->askCost + $me->size() * $balance->upkeep
            ? new OrderStep(StepTarget::place($nearest), Action::Ask)
            : null;
    }

    /**
     * Поиск столицы: расспросить в ближней деревне, потом — туда, куда сходятся слова стариков, или по дороге.
     *
     * @return list<OrderStep>
     */
    public function seek(BandView $me, RandomSource $rng): array
    {
        $ask = $this->ask($me);
        $steps = null === $ask ? [] : [$ask];
        $guess = $this->estimate($me);
        if (null !== $guess) {
            $steps[] = new OrderStep(StepTarget::side(Side::between($me->pos(), $guess)), Action::Explore, Deadline::Evening);
        } elseif ($me->knowsRoad()) {
            $steps[] = new OrderStep(StepTarget::road(), Action::Go, Deadline::Evening);
        } else {
            array_push($steps, ...$this->explore($me, $rng));
        }

        return $steps;
    }

    /**
     * Засадный план разбойника и мытаря: засада или застава у торга, а у чужой столицы — на дороге к ней.
     *
     * @param Action $what   засада или застава
     * @param int    $takeAt с какого числа людей идти брать город
     * @param int    $hire   скольких нанимать днём
     */
    public function ambushPlan(BandView $me, PublicInfo $info, RandomSource $rng, Action $what, Nrav $nrav, int $takeAt, int $hire): Order
    {
        if ($this->holds($me, $info)) {
            return new Order($nrav, $this->hold());
        }
        $otherHolds = $this->otherHolds($me, $info);
        $road = $otherHolds ? $this->roadSpot($me) : null;
        // Застава у чужого города берёт дань, а не лезет на стены; но в блокаде город голодает — пора брать.
        $tribute = Action::TollPost === $what && $me->size() < 7 && null !== $road && !($info->blockade && $me->size() >= 4);
        $late = $me->day() >= 10 && $me->size() >= $takeAt - 1;
        if (!$tribute && null !== $me->capital() && ($me->size() >= $takeAt || $late)) {
            return new Order($nrav, $this->take($me, $rng));
        }
        $spot = $road ?? $this->marketSpot($me, $info);
        if ($this->broke($me) || $me->size() <= 2 || null === $spot) {
            return new Order($nrav, $this->economy($me, $rng));
        }
        if (null !== $road && Action::TollPost === $what) {
            return new Order($nrav, $this->roadPost($road));
        }

        return new Order($nrav, $this->post($me, $spot, $what, $hire));
    }

    /**
     * Засада или застава с походом в село за людьми. Нанимают больше одного — пост ночь и утро, днём в село, к вечеру назад.
     *
     * @return list<OrderStep>
     */
    public function post(BandView $me, Cell $spot, Action $what, int $hire): array
    {
        $post = static fn (Deadline $until): OrderStep => new OrderStep(StepTarget::place($spot), $what, $until);
        $village = $this->bestVillage($me, $spot);
        $hireStep = null === $village ? [] : [new OrderStep(StepTarget::place($village), Action::SellAndHire, count: $hire)];
        [$before, $after] = $hire > 1 ? [Deadline::Noon, Deadline::Evening] : [Deadline::Evening, Deadline::Morning];

        return [$post($before), ...$hireStep, $post($after)];
    }

    /**
     * Застава на дороге у чужой столицы: блокада держится, пока стоят, — весь день на дороге, без похода в село.
     *
     * @return list<OrderStep>
     */
    public function roadPost(Cell $spot): array
    {
        return [new OrderStep(StepTarget::place($spot), Action::TollPost, Deadline::Evening)];
    }

    /**
     * Первый наказ игрока, пока своего нет: ближний лес — промышлять, ближняя деревня — продать; нрав «твёрдо».
     */
    public function firstOrder(BandView $me): ?Order
    {
        $steps = [];
        $forest = $this->nearest($me, $this->forests($me));
        if (null !== $forest) {
            $steps[] = new OrderStep(StepTarget::place($forest), Action::Hunt);
        }
        $village = $this->nearest($me, $this->villages($me));
        if (null !== $village) {
            $steps[] = new OrderStep(StepTarget::place($village), Action::Sell);
        }

        return [] === $steps ? null : new Order(Nrav::Firm, $steps);
    }

    /** @return list<Cell> известные леса, не выбитые и не гиблые */
    public function forests(BandView $me): array
    {
        $forests = [];
        foreach ($me->terrains() as $key => $terrain) {
            $cell = Cell::fromKey($key);
            if (Terrain::Forest === $terrain && !$me->isDepleted($cell) && !$me->isKnownDanger($cell)) {
                $forests[] = $cell;
            }
        }

        return $forests;
    }

    /** @return list<Cell> */
    public function villages(BandView $me): array
    {
        $villages = [];
        foreach ($me->terrains() as $key => $terrain) {
            if (Terrain::Village === $terrain) {
                $villages[] = Cell::fromKey($key);
            }
        }

        return $villages;
    }

    /** @param list<Cell> $cells ближайшая по кресту; при равенстве — первая */
    public function nearest(BandView $me, array $cells): ?Cell
    {
        $best = null;
        foreach ($cells as $cell) {
            if (null === $best || $cell->manh($me->pos()) < $best->manh($me->pos())) {
                $best = $cell;
            }
        }

        return $best;
    }

    /** Деревня, где выгоднее продать: основа цены × max(меха, 15) − 2,5 × шаги от $from. */
    public function bestVillage(BandView $me, ?Cell $from = null): ?Cell
    {
        $balance = $me->balance();
        $from ??= $me->pos();
        $best = null;
        $bestValue = 0.0;
        foreach ($this->villages($me) as $village) {
            $price = $balance->furPrice * ($me->isMarket($village) ? 1 : $balance->villagePriceShare);
            $value = $price * max($me->furs(), self::FUR_FLOOR) - $village->manh($from) * self::STEP_COST;
            if (null === $best || $value > $bestValue) {
                [$best, $bestValue] = [$village, $value];
            }
        }

        return $best;
    }

    /** В незнаемое: от края — к случайной клетке у середины карты, у середины — в любую из четырёх сторон. */
    private function away(BandView $me, RandomSource $rng): Side
    {
        $middle = intdiv($me->balance()->mapSize, 2);
        if ($me->pos()->manh(new Cell($middle, $middle)) > self::NEAR_MIDDLE) {
            $x = $middle + $rng->int(-self::NEAR_MIDDLE, self::NEAR_MIDDLE);
            $y = $middle + $rng->int(-self::NEAR_MIDDLE, self::NEAR_MIDDLE);

            return Side::between($me->pos(), new Cell($x, $y));
        }

        return $rng->pick([Side::North, Side::South, Side::West, Side::East]);
    }

    /** Разбор слов стариков: ближайшая непосещённая клетка не в горах, о которой правду говорят слова всех знакомых деревень. */
    private function estimate(BandView $me): ?Cell
    {
        $words = $me->words();
        if ([] === $words) {
            return null;
        }
        $size = $me->balance()->mapSize;
        $best = null;
        for ($y = 0; $y < $size; ++$y) {
            for ($x = 0; $x < $size; ++$x) {
                $cell = new Cell($x, $y);
                if (Terrain::Mountains === $me->terrain($cell) || $me->visited($cell)) {
                    continue;
                }
                foreach ($words as [$village, $said]) {
                    if (Side::between($village, $cell) !== $said->side || DistanceBand::fromSteps($village->manh($cell)) !== $said->distance) {
                        continue 2;
                    }
                }
                if (null === $best || $cell->manh($me->pos()) < $best->manh($me->pos())) {
                    $best = $cell;
                }
            }
        }

        return $best;
    }

    /** Место у торга: подход к деревне, где вчера продали больше всего, — ближний к боту известный сосед по кресту. */
    public function marketSpot(BandView $me, PublicInfo $info): ?Cell
    {
        $best = null;
        $bestRank = null;
        foreach ($this->villages($me) as $village) {
            $rank = [$info->soldYesterday[$village->key()] ?? 0.0, $me->isMarket($village), -$village->manh($me->pos())];
            if (null === $bestRank || $rank > $bestRank) {
                [$best, $bestRank] = [$village, $rank];
            }
        }
        if (null === $best) {
            return null;
        }
        $around = $best->neighbours4($me->balance()->mapSize);
        usort($around, static fn (Cell $a, Cell $b): int => $a->manh($me->pos()) <=> $b->manh($me->pos()));
        foreach ($around as $cell) {
            if (\in_array($me->terrain($cell), [Terrain::Field, Terrain::Forest, Terrain::Road], true) && !$me->isKnownDanger($cell)) {
                return $cell;
            }
        }

        return null;
    }

    /** Место на дороге у столицы, в 2–4 шагах. Дорога — по жребию от id дружины, чтобы посты расходились по разным путям. */
    public function roadSpot(BandView $me): ?Cell
    {
        $capital = $me->capital();
        if (null === $capital) {
            return null;
        }
        $bySide = [];
        foreach ($me->terrains() as $key => $terrain) {
            $cell = Cell::fromKey($key);
            $steps = $cell->manh($capital);
            if (Terrain::Road === $terrain && $steps >= self::ROAD_SPOT_MIN && $steps <= self::ROAD_SPOT_MAX && !$me->isKnownDanger($cell)) {
                $bySide[Side::between($capital, $cell)->word()][] = $cell;
            }
        }
        if ([] === $bySide) {
            return null;
        }
        ksort($bySide, \SORT_STRING);
        $sides = array_keys($bySide);

        return $this->nearest($me, $bySide[$sides[$me->id() % \count($sides)]]);
    }
}
