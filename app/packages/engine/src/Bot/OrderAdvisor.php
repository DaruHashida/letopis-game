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
 * Замыслы на вечер (правило 24): готовые наказы под положение дружины — из того, что она знает.
 * Шаги собирает тот же код, что у ботов (правило 23), так что баланс замыслов проверен прогонами.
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
    private const HOUSEHOLD_HIRE = 2;
    private const PUBLICAN_HIRE = 2;
    private const RAIDER_HIRE = 1;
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
            $this->trade($me, $info, $seen, $rng),
            $this->seek($me, $seen, $rng),
            $this->marketPost($me, $info, $seen),
            $this->roadAmbush($me, $seen),
            $this->capitalPost($me, $info),
            $this->siege($me, $info),
            $this->take($me, $info, $seen, $rng),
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
     * Промысел и торг (хозяйственник): известен невыбитый лес и село, где берут меха.
     *
     * @param list<Sighting> $seen
     */
    private function trade(BandView $me, PublicInfo $info, array $seen, RandomSource $rng): ?PlanIdea
    {
        $forest = $this->kit->nearest($me, $this->kit->forests($me));
        $village = $this->kit->bestVillage($me);
        if (null === $forest || null === $village) {
            return null;
        }
        $balance = $me->balance();
        $price = $balance->furPrice * ($me->isMarket($village) ? 1 : $balance->villagePriceShare);
        $income = $me->capacity() * $price;
        $gain = match (true) {
            $income >= 3 * $balance->hireCost => Gain::Treasury,
            $income >= 2 * $balance->hireCost => Gain::HireTwo,
            default => Gain::HireOne,
        };
        $steps = $this->kit->economy($me, $rng, count: self::HOUSEHOLD_HIRE);
        $danger = $this->danger($me, $steps);
        $others = $this->stronger($me, $seen, $steps);
        [$risk, $place, $band] = match (true) {
            null !== $danger => [Risk::Danger, $danger, null],
            ($info->soldYesterday[$village->key()] ?? 0.0) > self::CHEAP_SHARE * $balance->priceSaturation => [Risk::Cheap, $village, null],
            null !== $others => [Risk::Others, null, $others],
            $me->health() < self::BADLY_WOUNDED => [Risk::Wounded, null, null],
            default => [$this->money($me, 0.0) ?? Risk::Small, null, null],
        };

        return new PlanIdea(IdeaKind::Trade, $steps, $gain, $risk, $place, $band);
    }

    /**
     * Искать столицу (первопроходец): столица не найдена, а дружина слышала слова стариков или видела старую дорогу.
     *
     * @param list<Sighting> $seen
     */
    private function seek(BandView $me, array $seen, RandomSource $rng): ?PlanIdea
    {
        $words = $me->words();
        if (null !== $me->capital() || ([] === $words && !$me->knowsRoad())) {
            return null;
        }
        $steps = $this->kit->seek($me, $rng);
        $danger = $this->danger($me, $steps);
        $others = $this->stronger($me, $seen, $steps);
        [$risk, $place, $band] = match (true) {
            null !== $danger => [Risk::Danger, $danger, null],
            null !== $others => [Risk::Others, null, $others],
            default => [Risk::Rivals, null, null],
        };

        // Слова стариков ближней деревни — их и скажет воевода; без слов — «по старой дороге».
        $heard = null;
        foreach ($words as [$village]) {
            if (null === $heard || $village->manh($me->pos()) < $heard->manh($me->pos())) {
                $heard = $village;
            }
        }

        return new PlanIdea(IdeaKind::SeekCapital, $steps, Gain::Capital, $risk, $place, $band, $heard);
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
        $steps = $this->kit->post($me, $spot, Action::TollPost, self::PUBLICAN_HIRE);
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

        return new PlanIdea(IdeaKind::RoadAmbush, $this->kit->post($me, $spot, Action::Ambush, self::RAIDER_HIRE), Gain::Glory, $risk, band: $prey->bandId);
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
    private function take(BandView $me, PublicInfo $info, array $seen, RandomSource $rng): ?PlanIdea
    {
        $capital = $me->capital();
        if (null === $capital || $this->kit->holds($me, $info)) {
            return null;
        }
        $walls = $me->wallsSeen();
        if (null !== $info->holderId && null !== $walls && $me->strength() < $me->balance()->stormRatio * $walls->need) {
            return null;
        }
        $steps = $this->kit->take($me, $rng);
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
