<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Engine\Game;
use Poka\Engine\Geometry\Cell;

/**
 * Летопись в час выпуска: выпуск канала и донесения дружинам — по событиям и журналу тиков к этому часу.
 * Пишет по очереди, как прототип: сначала выпуск, потом донесения по порядку дружин; случай у летописца свой.
 */
final class Chronicle
{
    /** Часы выпусков: 8:00, 14:00, 20:00. */
    public const RELEASE_HOURS = [8, 14, 20];

    /** Сутки начинаются в 21:00; тик — десять минут. */
    private const START_MINUTE = 21 * 60;

    public readonly Places $places;

    /** @var array<int, ?int> дружина → с какого тика знает, где столица */
    private array $capitalKnown = [];

    /** @var array<int, list<array{int, Cell, string}>> дружина → [тик, клетка, имя] павших */
    private array $graves = [];

    public function __construct(
        public readonly Game $game,
        public readonly History $history,
        public readonly ChronicleState $state,
    ) {
        $this->places = new Places($game, $history);
        $announced = null;
        foreach ($history->entries() as $e) {
            if ('announce' === $e->type) {
                $announced ??= $e->tick;
            }
            if ('danger' === $e->type) {
                foreach ($e->names() as $name) {
                    $this->graves[$e->int('band')][] = [$e->tick, $e->cell(), $name];
                }
            }
            if ('battle' === $e->type) {
                foreach ($e->allFallen() as $bandId => $names) {
                    foreach ($names as $name) {
                        $this->graves[$bandId][] = [$e->tick, $e->cell(), $name];
                    }
                }
            }
        }
        foreach ($game->bands() as $band) {
            $id = $band->id();
            $ticks = null === $announced ? [] : [$announced];
            foreach ($history->ofBand($id) as $e) {
                if ($id === $e->band() && (('enter' === $e->type && [] !== $e->cells('new_c')) || 'found' === $e->type)) {
                    $ticks[] = $e->tick;
                }
            }
            $this->capitalKnown[$id] = [] === $ticks ? null : min($ticks);
        }
    }

    /** Тик — выпуск? Тогда его час, иначе null. */
    public static function releaseHour(int $tick): ?int
    {
        $minute = (self::START_MINUTE + $tick * 10) % 1440;

        return 0 === $minute % 60 && \in_array(intdiv($minute, 60), self::RELEASE_HOURS, true) ? intdiv($minute, 60) : null;
    }

    /** Прошлый выпуск перед тиком $tick; до первого — начало сезона. */
    public static function previousRelease(int $tick): int
    {
        for ($t = $tick - 1; $t > 0; --$t) {
            if (null !== self::releaseHour($t)) {
                return $t;
            }
        }

        return 0;
    }

    /**
     * Выпуск канала и донесения в час $tick.
     *
     * @return array{edition: array{title: string, news: list<string>, roads: list<string>, market: list<string>, rumors: list<string>, summary: list<string>}, reports: array<int, array{title: string, story: list<string>, people: list<string>, info: list<string>, sketch: ?array{rows: list<string>, legend: string, names: list<string>}}>} донесения — по id дружины
     */
    public function release(int $tick): array
    {
        $hour = self::releaseHour($tick) ?? throw new \LogicException("Тик {$tick} — не час выпуска.");
        $from = self::previousRelease($tick);
        $edition = (new ChannelEdition($this))->build($from, $tick, $hour);
        $reports = [];
        foreach ($this->game->bands() as $band) {
            $builder = 20 === $hour ? new EveningReport($this, $band) : new DayReport($this, $band);
            $report = $builder->build($from, $tick);
            if (null !== $report) {
                $reports[$band->id()] = $report;
            }
        }

        return ['edition' => $edition, 'reports' => $reports];
    }

    /** @return array{int, int} день сезона (с первого) и час */
    public static function clock(int $tick): array
    {
        $minute = self::START_MINUTE + $tick * 10;

        return [intdiv($minute, 1440) + 1, intdiv($minute % 1440, 60)];
    }

    /** Летописная пометка времени для канала: «Утром», «В ночь на пятый день». */
    public static function period(int $tick): string
    {
        [$day, $hour] = self::clock($tick);
        $ordinals = PhraseBook::ORD_ACC;

        return match (true) {
            20 === $hour => 'Поздно вечером',
            $hour >= 21 => 'В ночь на '.$ordinals[min($day, \count($ordinals) - 1)].' день',
            $hour < 5 => 'В ночь на '.$ordinals[min($day - 1, \count($ordinals) - 1)].' день',
            $hour < 11 => 'Утром',
            $hour < 14 => 'В полдень',
            $hour < 17 => 'После полудня',
            default => 'К вечеру',
        };
    }

    public function at(int $bandId, int $tick): BandTrace
    {
        return $this->history->at($bandId, $tick);
    }

    /** Чем занята дружина, как это пишут: «разведывает на юг». */
    public static function label(BandTrace $row): string
    {
        return $row->activity->value.(null === $row->scouting ? '' : ' на '.$row->scouting->word());
    }

    /** Кто держал столицу к началу тика. */
    public function holderAt(int $tick): ?int
    {
        foreach ($this->game->bands() as $band) {
            if ($this->at($band->id(), $tick)->holds) {
                return $band->id();
            }
        }

        return null;
    }

    /** Перекрыты ли дороги к столице к тику $tick. */
    public function blockadeAt(int $tick): bool
    {
        $on = false;
        foreach ($this->history->between(0, $tick) as $e) {
            if ('blockade' === $e->type) {
                $on = $e->flag('on');
            }
        }

        return $on;
    }

    /** Где стояла застава, когда брала плату: в событии клетки нет — там, где стоял платящий. */
    public function tollCell(Entry $toll): Cell
    {
        return isset($toll->data['cell']) ? $toll->cell() : $this->at($toll->int('to'), $toll->tick + 1)->cell;
    }

    public function capitalKnownAt(int $bandId): ?int
    {
        return $this->capitalKnown[$bandId] ?? null;
    }

    /** @return list<array{int, Cell, string}> */
    public function graves(int $bandId): array
    {
        return $this->graves[$bandId] ?? [];
    }

    public function genitive(int $bandId): string
    {
        $prince = $this->game->band($bandId)->prince();

        return PhraseBook::GENITIVE[$prince] ?? throw new \LogicException("Нет родительного падежа для князя {$prince}.");
    }

    /** «люди Ратмира» */
    public function men(int $bandId): string
    {
        return 'люди '.$this->genitive($bandId);
    }

    /** «людей Ратмира» */
    public function mens(int $bandId): string
    {
        return 'людей '.$this->genitive($bandId);
    }

    /** «людьми Ратмира» */
    public function withMen(int $bandId): string
    {
        return 'людьми '.$this->genitive($bandId);
    }

    public function dangerName(Cell $cell): string
    {
        return $this->danger($cell)[0];
    }

    public function dangerVerb(Cell $cell): string
    {
        return $this->danger($cell)[1];
    }

    /**
     * @param non-empty-list<string> $options
     */
    public function pick(string $key, array $options): string
    {
        return $this->state->pick($key, $options);
    }

    /** @return array{string, string} */
    private function danger(Cell $cell): array
    {
        $kind = $this->game->world()->dangerAt($cell) ?? throw new \LogicException(\sprintf('В %d,%d нет гиблого места.', $cell->x, $cell->y));

        return PhraseBook::DANGERS[$kind->value];
    }
}
