<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Person;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Event\Type\BattleFought;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;

/**
 * Сезон по наказам ботов прототипа — то же, что dump_season.py. Наказы — файл СИД.jsonl в папке $NAKAZY,
 * без неё — в nakazy/ рядом: там сиды из season.sha256.
 */
final class SeasonDump
{
    public static function ofSeed(int $seed): string
    {
        $game = SeasonBuilder::build(new Balance(), $seed);
        $out = [];
        foreach (self::orders($seed) as $tick => $orders) {
            array_push($out, ...array_map(self::event(...), $game->advanceTo($tick)));
            foreach ($orders as $bandId => $order) {
                $game->submitOrder($bandId, $order);
            }
        }
        array_push($out, ...array_map(self::event(...), $game->advanceTo($game->balance()->seasonTicks())));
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

    /** @param list<mixed> $where */
    private static function target(array $where): StepTarget
    {
        return match ($where[0]) {
            'место' => StepTarget::place(new Cell(...$where[1])),
            'здесь' => StepTarget::here(),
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
        if (\in_array($event->type()->value, ['wiped', 'out'], true)) {
            // Этого ключа в прототипе нет: он нужен летописи.
            unset($payload['names']);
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
