<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Person;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Type\BattleFought;
use Poka\Engine\Event\Type\Hired;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Order\TargetKind;
use Poka\Engine\Random\SeededRandom;

/**
 * Сезон по наказам ботов прототипа — то же, что dump_season.py. Наказы — файл СИД.jsonl в папке $NAKAZY,
 * без неё — в nakazy/ рядом: там сиды из season.sha256. withBots() — сезон, где наказы отдают боты движка (dump_boty.py).
 */
final class SeasonDump
{
    /** Мир сезона s — от сида 5000 + s, места — по жребию от s, как в progon.py: иначе места связаны с картой. */
    private const WORLD_SEED = 5000;

    public static function ofSeed(int $seed): string
    {
        $game = SeasonBuilder::build(new Balance(), self::WORLD_SEED + $seed);
        $events = [];
        foreach (self::orders($seed) as $tick => $orders) {
            array_push($events, ...$game->advanceTo($tick));
            foreach ($orders as $bandId => $order) {
                $game->submitOrder($bandId, $order);
            }
        }
        array_push($events, ...$game->advanceTo($game->balance()->seasonTicks()));

        return self::report($game, $events);
    }

    public static function withBots(int $seed): string
    {
        /** @var \ArrayObject<int, array{int, Order}> $given */
        $given = new \ArrayObject();
        $bots = array_map(
            static fn (BotStyle $style): BotStyle => new OrderRecorder($style, $given),
            SeededRandom::fromSeed($seed)->shuffle(BotStyles::all()),
        );
        $game = SeasonBuilder::build(new Balance(), self::WORLD_SEED + $seed, $bots);
        $lines = [];
        $events = [];
        // Наказы отдают в 21:00 — в первом тике каждых суток.
        for ($tick = 0; $tick < $game->balance()->seasonTicks(); $tick += $game->balance()->ticksPerDay) {
            array_push($events, ...$game->advanceTo($tick + 1));
            foreach ($given as [$bandId, $order]) {
                $lines[] = self::orderLine($tick, $bandId, $order);
            }
            $given->exchangeArray([]);
        }
        array_push($events, ...$game->advanceTo($game->balance()->seasonTicks()));

        return implode('', array_map(static fn (string $line): string => $line."\n", $lines)).self::report($game, $events);
    }

    /** @param list<GameEvent> $events */
    private static function report(Game $game, array $events): string
    {
        $out = array_map(self::event(...), $events);
        $capital = $game->world()->capital();
        $out[] = \sprintf('столица %s стены %d', $capital->holderId() ?? 'None', $capital->walls());
        foreach ($game->bands() as $band) {
            array_push($out, ...self::state($band));
        }
        $out[] = 'random '.$game->random()->int(0, 0xFFFFFFFE);

        return implode("\n", $out)."\n";
    }

    /** @return array<int, array<int, Order>> тик → дружина → наказ */
    private static function orders(int $seed): array
    {
        $file = (getenv('NAKAZY') ?: __DIR__.'/nakazy').'/'.$seed.'.jsonl';
        $orders = [];
        foreach (file($file, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: throw new \RuntimeException("Нет наказов: {$file}.") as $line) {
            /** @var array{тик: int, дружина: int, нрав: string, шаги: list<array{куда: list<mixed>, что: string, до: string, сколько: int}>} $raw */
            $raw = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
            $steps = array_map(static fn (array $step): OrderStep => new OrderStep(
                self::target($step['куда']),
                Action::from($step['что']),
                Deadline::from($step['до']),
                $step['сколько'],
            ), $raw['шаги']);
            $orders[$raw['тик']][$raw['дружина']] = new Order(Nrav::from($raw['нрав']), $steps);
        }

        return $orders;
    }

    /** Наказ строкой JSON, как его пишет dump_season.py. */
    private static function orderLine(int $tick, int $bandId, Order $order): string
    {
        $steps = array_map(static fn (OrderStep $step): array => [
            'куда' => match ($step->target->kind) {
                TargetKind::Place => ['место', [$step->target->cell?->x, $step->target->cell?->y]],
                TargetKind::Capital => ['столица'],
                TargetKind::Road => ['дорога'],
                TargetKind::Side => ['сторона', $step->target->side?->word()],
            },
            'что' => $step->action->value,
            'до' => $step->deadline->value,
            'сколько' => $step->count,
        ], $order->steps);

        return json_encode(['тик' => $tick, 'дружина' => $bandId, 'нрав' => $order->nrav->value, 'шаги' => $steps], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /** @param list<mixed> $where */
    private static function target(array $where): StepTarget
    {
        return match ($where[0]) {
            'место' => StepTarget::place(new Cell(...$where[1])),
            'столица' => StepTarget::capital(),
            'дорога' => StepTarget::road(),
            'сторона' => StepTarget::side(self::side($where[1])),
            default => throw new \InvalidArgumentException('Нет такого «куда»: '.json_encode($where)),
        };
    }

    private static function side(mixed $word): Side
    {
        foreach (Side::cases() as $side) {
            if ($side->word() === $word) {
                return $side;
            }
        }
        throw new \InvalidArgumentException('Нет такой стороны: '.json_encode($word));
    }

    private static function event(GameEvent $event): string
    {
        $payload = $event->payload();
        if ($event instanceof BattleFought) {
            $payload['fallen'] = new \ArrayObject($event->fallen);
        }
        // Этих ключей в прототипе нет: они нужны летописи.
        if (\in_array($event->type()->value, ['wiped', 'out'], true)) {
            unset($payload['names']);
        }
        if ($event instanceof Hired) {
            unset($payload['trait']);
        }

        return PythonJson::encode([$event->tick(), $event->type()->value, $payload]);
    }

    /** @return list<string> */
    private static function state(Band $band): array
    {
        $sources = $band->glory()->bySource();
        ksort($sources, \SORT_STRING);

        return [
            \sprintf(
                'дружина %d %d,%d ход %d меха %.6f серебро %.6f слава %d (%s) разгромов %d выбыла %d',
                $band->id(),
                $band->pos()->x,
                $band->pos()->y,
                $band->transit()->ticksLeft ?? 0,
                $band->furs(),
                $band->silver(),
                $band->glory()->total(),
                implode(' ', array_map(static fn (string $source, int $glory): string => $source.':'.$glory, array_keys($sources), $sources)),
                $band->wipes(),
                $band->isOut(),
            ),
            'люди '.implode(' ', array_map(static fn (Person $person): string => \sprintf('%s:%.6f', $person->name(), $person->health()), $band->people())),
        ];
    }
}
