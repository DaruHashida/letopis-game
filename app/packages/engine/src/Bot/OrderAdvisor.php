<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Order\TargetKind;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\World\Terrain;

/**
 * Замыслы на вечер (правило 24): дела под положение дружины — из того, что она знает. Каждый замысел — один шаг наказа,
 * князь собирает из них наказ до трёх шагов. Места и сроки выбирает тот же код, что у ботов (правило 23).
 */
final readonly class OrderAdvisor
{
    private const MAX_IDEAS = 5;
    /** Изранены — среднее здоровье ниже этого: пора отлежаться. */
    private const WOUNDED = 80.0;
    /** Так изранены, что слабые не дойдут. */
    private const BADLY_WOUNDED = 50.0;
    private const SIEGE_PEOPLE = 4;
    private const HIRE_AT_ONCE = 3;
    /** Насколько близко к цели шага чужие и гиблые места — это риск. */
    private const NEAR = 2;
    /** Цена падает ниже 0,7 основы, когда продано больше 0,3 насыщения торга (правило 09). */
    private const CHEAP_SHARE = 0.3;

    public function __construct(private BotKit $kit = new BotKit())
    {
    }

    /**
     * @param list<Sighting> $seen кого дружина видела; в счёт идут последние сутки
     * @param int            $tick час, когда воевода приносит замыслы
     *
     * @return list<PlanIdea> не больше пяти, в порядке таблицы правила
     */
    public function advise(BandView $me, PublicInfo $info, array $seen, int $tick, RandomSource $rng): array
    {
        $seen = array_values(array_filter($seen, static fn (Sighting $s): bool => $s->bandId !== $me->id() && $tick - $s->tick <= $me->balance()->ticksPerDay));
        $ideas = array_values(array_filter([
            $this->hunt($me, $seen),
            $this->sell($me, $info, $seen),
            ...$this->search($me, $seen, $rng),
            $this->marketPost($me, $info, $seen),
            $this->roadAmbush($me, $seen),
            $this->capitalPost($me, $info),
            $this->siege($me, $info),
            $this->take($me, $info, $seen),
            $this->hold($me, $info, $seen),
            $this->hire($me),
            $this->rest($me, $info, $seen),
        ]));

        return self::varied($ideas);
    }

    /**
     * Больше пяти — самые разные по выгоде, порядок таблицы сохраняется.
     *
     * @param list<PlanIdea> $ideas
     *
     * @return list<PlanIdea>
     */
    private static function varied(array $ideas): array
    {
        if (\count($ideas) <= self::MAX_IDEAS) {
            return $ideas;
        }
        $keep = [];
        $profits = [];
        foreach ($ideas as $i => $idea) {
            if (!isset($profits[$idea->kind->profit()])) {
                $profits[$idea->kind->profit()] = true;
                $keep[$i] = $idea;
            }
        }
        foreach ($ideas as $i => $idea) {
            if (\count($keep) >= self::MAX_IDEAS) {
                break;
            }
            $keep[$i] ??= $idea;
        }
        ksort($keep);

        return array_values(\array_slice($keep, 0, self::MAX_IDEAS, true));
    }

    /**
     * Промысел (хозяйственник): известен невыбитый лес.
     *
     * @param list<Sighting> $seen
     */
    private function hunt(BandView $me, array $seen): ?PlanIdea
    {
        $forest = $this->kit->nearest($me, $this->kit->forests($me));
        if (null === $forest) {
            return null;
        }
        $step = new OrderStep(StepTarget::place($forest), Action::Hunt);
        [$risk, $place, $band] = $this->trouble($me, $seen, $step) ?? [$this->money($me, 0.0) ?? Risk::Small, null, null];

        return new PlanIdea(IdeaKind::Hunt, [$step], $this->furs($me), $risk, $place, $band);
    }

    /**
     * Продать меха (хозяйственник): известно село, где берут меха.
     *
     * @param list<Sighting> $seen
     */
    private function sell(BandView $me, PublicInfo $info, array $seen): ?PlanIdea
    {
        $village = $this->kit->bestVillage($me);
        if (null === $village) {
            return null;
        }
        $step = new OrderStep(StepTarget::place($village), Action::Sell);
        $cheap = ($info->soldYesterday[$village->key()] ?? 0.0) > self::CHEAP_SHARE * $me->balance()->priceSaturation;
        [$risk, $place, $band] = $cheap ? [Risk::Cheap, $village, null] : ($this->trouble($me, $seen, $step) ?? [Risk::Small, null, null]);

        return new PlanIdea(IdeaKind::Sell, [$step], $this->furs($me), $risk, $place, $band);
    }

    /** Сколько дадут за полные мешки в лучшем селе: на одного, на двоих или казна наполнится. */
    private function furs(BandView $me): Gain
    {
        $balance = $me->balance();
        $village = $this->kit->bestVillage($me);
        $price = $balance->furPrice * (null !== $village && $me->isMarket($village) ? 1 : $balance->villagePriceShare);
        $income = $me->capacity() * $price;

        return match (true) {
            $income >= 3 * $balance->hireCost => Gain::Treasury,
            $income >= 2 * $balance->hireCost => Gain::HireTwo,
            default => Gain::HireOne,
        };
    }

    /**
     * Пока столица не найдена (первопроходец): расспросить стариков ближней деревни и искать столицу —
     * туда, куда сходятся их слова, или по старой дороге. Искать — только со словами или по дороге.
     *
     * @param list<Sighting> $seen
     *
     * @return array{?PlanIdea, ?PlanIdea}
     */
    private function search(BandView $me, array $seen, RandomSource $rng): array
    {
        if (null !== $me->capital()) {
            return [null, null];
        }
        $ask = $this->kit->ask($me);
        $words = $me->words();
        $seek = null;
        if ([] !== $words || $me->knowsRoad()) {
            $steps = $this->kit->seek($me, $rng);
            $go = $steps[\count($steps) - 1];
            // Слова стариков ближней деревни — их и скажет воевода; без слов — «по старой дороге».
            $heard = null;
            foreach ($words as [$village]) {
                if (null === $heard || $village->manh($me->pos()) < $heard->manh($me->pos())) {
                    $heard = $village;
                }
            }
            [$risk, $place, $band] = $this->trouble($me, $seen, $go) ?? [Risk::Rivals, null, null];
            $seek = new PlanIdea(IdeaKind::SeekCapital, [$go], Gain::Capital, $risk, $place, $band, $heard);
        }
        if (null !== $ask) {
            [$risk, $place, $band] = $this->trouble($me, $seen, $ask) ?? [$this->money($me, $me->balance()->askCost) ?? Risk::Small, null, null];
            $ask = new PlanIdea(IdeaKind::Ask, [$ask], Gain::Words, $risk, $place, $band);
        }

        return [$ask, $seek];
    }

    /**
     * Беда у цели шага, сильные чужие рядом, тяжёлые раны — что из этого есть, по важности.
     *
     * @param list<Sighting> $seen
     *
     * @return array{Risk, ?Cell, ?int}|null
     */
    private function trouble(BandView $me, array $seen, OrderStep $step): ?array
    {
        $danger = $this->danger($me, [$step]);
        $others = $this->stronger($me, $seen, [$step]);

        return match (true) {
            null !== $danger => [Risk::Danger, $danger, null],
            null !== $others => [Risk::Others, null, $others],
            $me->health() < self::BADLY_WOUNDED => [Risk::Wounded, null, null],
            default => null,
        };
    }

    /**
     * Застава у торга (мытарь): известен торг, где вчера продавали.
     *
     * @param list<Sighting> $seen
     */
    private function marketPost(BandView $me, PublicInfo $info, array $seen): ?PlanIdea
    {
        $traded = false;
        foreach ($this->kit->villages($me) as $village) {
            $traded = $traded || ($me->isMarket($village) && ($info->soldYesterday[$village->key()] ?? 0.0) > 0);
        }
        $spot = $traded ? $this->kit->marketSpot($me, $info) : null;
        if (null === $spot) {
            return null;
        }
        $steps = [new OrderStep(StepTarget::place($spot), Action::TollPost, Deadline::Evening)];
        $others = $this->stronger($me, $seen, $steps);

        return new PlanIdea(IdeaKind::MarketPost, $steps, Gain::Treasury, null === $others ? Risk::Small : Risk::Others, band: $others);
    }

    /**
     * Засада на дороге (разбойник): известна дорога, и на ней или рядом видели чужих. Где никто не ходит — засады нет.
     *
     * @param list<Sighting> $seen
     */
    private function roadAmbush(BandView $me, array $seen): ?PlanIdea
    {
        $best = null;
        foreach ($me->terrains() as $key => $terrain) {
            $cell = Cell::fromKey($key);
            if (Terrain::Road !== $terrain || $me->isKnownDanger($cell)) {
                continue;
            }
            foreach ($seen as $sighting) {
                // Садимся там, где видели чужих: свежая встреча важнее, потом ближе к ней, потом ближе к нам.
                $rank = [$sighting->tick, -$sighting->cell->cheb($cell), -$cell->manh($me->pos())];
                if ($sighting->cell->cheb($cell) <= self::NEAR && (null === $best || $rank > $best[0])) {
                    $best = [$rank, $cell, $sighting];
                }
            }
        }
        if (null === $best) {
            return null;
        }
        [, $spot, $prey] = $best;
        $risk = match (true) {
            $prey->stronger => Risk::StrongerAmbush,
            $prey->people < $me->size() => Risk::Weaker,
            default => Risk::Even,
        };

        return new PlanIdea(IdeaKind::RoadAmbush, [new OrderStep(StepTarget::place($spot), Action::Ambush, Deadline::Evening)], Gain::Glory, $risk, band: $prey->bandId);
    }

    /** Пост на дороге к столице (мытарь): столицу держит другой, и известна старая дорога к ней. */
    private function capitalPost(BandView $me, PublicInfo $info): ?PlanIdea
    {
        $spot = $this->kit->otherHolds($me, $info) ? $this->kit->roadSpot($me) : null;

        return null === $spot ? null : new PlanIdea(IdeaKind::CapitalPost, $this->kit->roadPost($spot), Gain::Treasury, Risk::Others, band: $info->holderId);
    }

    /** Осадить столицу (осадник): столицу держит другой, у нас не меньше четырёх человек. */
    private function siege(BandView $me, PublicInfo $info): ?PlanIdea
    {
        if (!$this->kit->otherHolds($me, $info) || $me->size() < self::SIEGE_PEOPLE) {
            return null;
        }

        return new PlanIdea(IdeaKind::Siege, [new OrderStep(StepTarget::capital(), Action::Siege, Deadline::Evening)], Gain::Glory, Risk::Walls, band: $info->holderId);
    }

    /**
     * Взять столицу (осадник): столицу держит другой или она пуста, и наших сил хватает на штурм.
     * Защитников за стенами не видели — сил не знаем: замысел есть, риск — стены.
     *
     * @param list<Sighting> $seen
     */
    private function take(BandView $me, PublicInfo $info, array $seen): ?PlanIdea
    {
        $capital = $me->capital();
        if (null === $capital || $this->kit->holds($me, $info)) {
            return null;
        }
        $walls = $me->wallsSeen();
        if (null !== $info->holderId && null !== $walls && $me->strength() < $me->balance()->stormRatio * $walls->need) {
            return null;
        }
        $steps = [new OrderStep(StepTarget::capital(), Action::Take)];
        if (null !== $info->holderId) {
            return new PlanIdea(IdeaKind::Take, $steps, Gain::GloryBig, Risk::Walls, band: $info->holderId);
        }
        $others = $this->stronger($me, $seen, $steps);

        return new PlanIdea(IdeaKind::Take, $steps, Gain::GloryBig, null === $others ? Risk::Small : Risk::Others, band: $others);
    }

    /**
     * Держать столицу: мы держатель.
     *
     * @param list<Sighting> $seen
     */
    private function hold(BandView $me, PublicInfo $info, array $seen): ?PlanIdea
    {
        if (!$this->kit->holds($me, $info)) {
            return null;
        }
        $others = $this->stronger($me, $seen, $this->kit->hold());
        [$risk, $band] = match (true) {
            $info->blockade => [Risk::Hunger, null],
            null !== $others => [Risk::Others, $others],
            $me->health() < self::BADLY_WOUNDED => [Risk::Wounded, null],
            default => [Risk::Small, null],
        };

        return new PlanIdea(IdeaKind::Hold, $this->kit->hold(), Gain::GloryBig, $risk, band: $band);
    }

    /** Набрать людей (терпеливый): серебра хватает хотя бы на одного. Нанимают столько, на скольких хватит, до трёх. */
    private function hire(BandView $me): ?PlanIdea
    {
        $balance = $me->balance();
        $village = $this->kit->bestVillage($me);
        $free = $me->silver() - $me->size() * $balance->upkeep - $balance->hireReserve;
        $count = 0;
        $spent = 0.0;
        // Каждый следующий в том же селе дороже: 50, 100, 150 (правило 10).
        while ($count < min(self::HIRE_AT_ONCE, $balance->maxPeople - $me->size()) && $spent + $balance->hireCost * ($count + 1) <= $free) {
            ++$count;
            $spent += $balance->hireCost * $count;
        }
        if (null === $village || 0 === $count) {
            return null;
        }

        return new PlanIdea(IdeaKind::Hire, [new OrderStep(StepTarget::place($village), Action::SellAndHire, count: $count)], Gain::People, $this->money($me, $spent) ?? Risk::Small);
    }

    /**
     * Отлежаться и лечиться: люди изранены. Шагов нет — воевода сам ставит лагерь и лечит, держатель лечит в городе (правила 05, 20).
     *
     * @param list<Sighting> $seen
     */
    private function rest(BandView $me, PublicInfo $info, array $seen): ?PlanIdea
    {
        if ($me->health() >= self::WOUNDED) {
            return null;
        }
        $others = null;
        foreach ($seen as $sighting) {
            if ($sighting->stronger && $sighting->cell->cheb($me->pos()) <= self::NEAR) {
                $others ??= $sighting->bandId;
            }
        }

        return new PlanIdea(IdeaKind::Rest, [], Gain::Health, null === $others ? Risk::Small : Risk::Others, band: $others);
    }

    /** Хватит ли казны после трат: на один вечер — риск, ни на один — платить нечем. */
    private function money(BandView $me, float $spent): ?Risk
    {
        $wage = $me->size() * $me->balance()->upkeep;
        $left = $me->silver() - $spent;

        return match (true) {
            $left < $wage => Risk::NoPay,
            $left < 2 * $wage => Risk::OneEvening,
            default => null,
        };
    }

    /**
     * Известное гиблое место у цели одного из шагов.
     *
     * @param list<OrderStep> $steps
     */
    private function danger(BandView $me, array $steps): ?Cell
    {
        foreach (self::places($me, $steps) as $place) {
            foreach ($me->terrains() as $key => $terrain) {
                $cell = Cell::fromKey($key);
                if ($me->isKnownDanger($cell) && $cell->cheb($place) <= 1) {
                    return $cell;
                }
            }
        }

        return null;
    }

    /**
     * Кто сильнее нас ходит у цели одного из шагов.
     *
     * @param list<Sighting>  $seen
     * @param list<OrderStep> $steps
     */
    private function stronger(BandView $me, array $seen, array $steps): ?int
    {
        foreach (self::places($me, $steps) as $place) {
            foreach ($seen as $sighting) {
                if ($sighting->stronger && $sighting->cell->cheb($place) <= self::NEAR) {
                    return $sighting->bandId;
                }
            }
        }

        return null;
    }

    /**
     * @param list<OrderStep> $steps
     *
     * @return list<Cell> клетки, куда ведут шаги: место или известная столица
     */
    private static function places(BandView $me, array $steps): array
    {
        $cells = [];
        foreach ($steps as $step) {
            $cell = TargetKind::Capital === $step->target->kind ? $me->capital() : $step->target->cell;
            if (null !== $cell) {
                $cells[] = $cell;
            }
        }

        return $cells;
    }
}
