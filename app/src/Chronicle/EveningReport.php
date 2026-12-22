<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Decision\Motive;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\TargetKind;
use Poka\Engine\World\Terrain;

/**
 * Вечернее донесение: к обстановке — путь, белые пятна, гиблые места, как сработал наказ за день; и чертёж.
 */
final class EveningReport extends ReportBuilder
{
    private const DAY = 138;
    private const IDLE_WORTH_SAYING = 12;

    protected function landmarks(): int
    {
        return 5;
    }

    protected function more(ReportScene $scene, array $people, array $paths, bool $capitalKnown): array
    {
        $c = $this->chronicle;
        $places = $c->places;
        $id = $scene->id;
        $to = $scene->to;
        $pos = $this->here($scene);
        [$dist, $prev, $map] = $paths;
        $info = [];
        $capital = $c->game->world()->capital()->cell();
        $goal = null;
        if ($capitalKnown && !$pos->equals($capital) && isset($dist[$capital->key()])) {
            $goal = [$capital, 'столица', 'Путь к столице'];
        } elseif (Terrain::Village !== $places->terrain($pos)) {
            $nearest = null;
            foreach ($places->knownVillages($id, $to) as $village) {
                if (isset($dist[$village->key()]) && (null === $nearest || $dist[$village->key()] < $dist[$nearest->key()])) {
                    $nearest = $village;
                }
            }
            if (null !== $nearest) {
                $goal = [$nearest, $places->village($nearest)[0], 'Путь до ближней деревни'];
            }
        }
        if (null !== $goal) {
            $route = $places->route(self::path($prev, $pos, $goal[0]), $map, $goal[1]);
            if (null !== $route) {
                $info[] = "{$goal[2]}: {$route}.";
            }
        }
        $unexplored = $places->unexplored($id, $to, $pos);
        if ([] !== $unexplored) {
            $info[] = 'Не бывали: '.Words::join(array_map(static fn (string $side): string => PhraseBook::AT_SIDE[$side], $unexplored)).'.';
        }
        $bad = $this->dangers($scene, $pos);
        if ([] !== $bad) {
            $info[] = 'Гиблые места: '.implode('; ', array_map(fn (Cell $cell): string => $this->whereBad($scene, $cell, $pos), $bad)).'.';
        }
        $plan = $scene->band->plan();
        if (null !== $plan) {
            $info[] = $this->orderSummary($scene, $plan->order->steps);
        }

        return $info;
    }

    protected function sketch(ReportScene $scene): array
    {
        return $this->chronicle->places->sketch($scene->id, $scene->to, $this->here($scene));
    }

    /** @return list<Cell> два ближних гиблых места, куда дружина попадала */
    private function dangers(ReportScene $scene, Cell $pos): array
    {
        $cells = [];
        foreach ($this->chronicle->history->ofBand($scene->id) as $e) {
            if ('danger' === $e->type && $scene->id === $e->band() && $e->tick < $scene->to) {
                $cells[$e->cell()->key()] = $e->cell();
            }
        }
        ksort($cells);
        $cells = array_values($cells);
        usort($cells, static fn (Cell $a, Cell $b): int => $a->manh($pos) <=> $b->manh($pos));

        return \array_slice($cells, 0, 2);
    }

    private function whereBad(ReportScene $scene, Cell $cell, Cell $pos): string
    {
        $place = $this->chronicle->places->place($cell, $scene->id, $scene->to);
        if (!str_contains($place, ' от ')) {
            $side = Words::side($pos, $cell);
            $place = null === $side ? 'прямо здесь' : Words::hours($cell->manh($pos) * 11).' '.PhraseBook::ON_SIDE[$side].' отсюда';
        }

        return $this->chronicle->dangerName($cell).' '.$place;
    }

    /**
     * Как сработал наказ за день: исход каждого шага и что воевода делал сам.
     *
     * @param list<OrderStep> $steps
     */
    private function orderSummary(ReportScene $scene, array $steps): string
    {
        $c = $this->chronicle;
        $id = $scene->id;
        $from = max(0, $scene->to - self::DAY);
        $outcome = [];
        $emptyWoods = [];
        foreach ($c->history->ofBand($id) as $e) {
            if ($e->tick < $from || $e->tick >= $scene->to || $id !== $e->band()) {
                continue;
            }
            if ('step' === $e->type) {
                $outcome[$e->int('i')] ??= $e->flag('stuck') ? 'не вышло' : ($e->flag('done') ? 'сделали' : 'срок вышел');
            }
            if ('empty_wood' === $e->type) {
                $emptyWoods[$e->cell()->key()] = true;
            }
        }
        $log = $this->ruleLog($scene, $from);
        $parts = [];
        foreach ($steps as $i => $step) {
            $result = $outcome[$i] ?? (\in_array("шаг {$i}", $log, true) ? 'делали до конца дня' : 'не дошли');
            if (Action::Hunt === $step->action && TargetKind::Place === $step->target->kind && null !== $step->target->cell && isset($emptyWoods[$step->target->cell->key()])) {
                $result = 'сделали' === $result ? 'лес оказался выбит, мешки набили в другом' : 'лес оказался выбит, промышляли в другом';
            }
            $parts[] = ($i + 1).') '.OrderWords::step($this->chronicle->places, $scene->id, $scene->to, $step).' — '.$result;
        }
        $extra = [];
        if (\in_array(Motive::SelfHeal->value, $log, true)) {
            $extra[] = 'раненых воевода сам повёл лечиться';
        }
        if (\in_array(Motive::Nrav->value, $log, true)) {
            $extra[] = 'встречали чужих по нраву';
        }
        $idle = \count(array_filter($log, static fn (string $x): bool => Motive::AfterOrder->value === $x));
        if ($idle >= self::IDLE_WORTH_SAYING && $c->holderAt($scene->to) !== $id) {
            $extra[] = 'после наказа стояли без дела '.Words::hours($idle);
        }

        return 'Наказ за день: '.([] === $parts ? 'шагов не было' : implode('; ', $parts)).'.'.([] === $extra ? '' : ' '.Words::cap(implode('; ', $extra)).'.');
    }

    /**
     * Чем воевода руководствовался в каждый тик, когда решал: «шаг N» или правило. Пока выбирались из беды,
     * в журнале остаётся то, чем были заняты до неё.
     *
     * @return list<string>
     */
    private function ruleLog(ReportScene $scene, int $from): array
    {
        $log = [];
        $last = null;
        foreach ($this->chronicle->history->rows($scene->id, 0, $scene->to) as $row) {
            if (null === $row->motive) {
                continue;
            }
            if (Motive::Trouble !== $row->motive) {
                $last = Motive::Order === $row->motive ? "шаг {$row->step}" : $row->motive->value;
            }
            if ($row->tick >= $from && null !== $last) {
                $log[] = $last;
            }
        }

        return $log;
    }
}
