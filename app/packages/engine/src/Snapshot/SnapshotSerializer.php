<?php

declare(strict_types=1);

namespace Poka\Engine\Snapshot;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Bot\Bots;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Order\Order;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\World\World;

/**
 * Хранитель: сезон между тиками ↔ массив для JSON. Приложению не нужно знать, что внутри.
 *
 * В снимок идёт всё, что меняется: мир, дружины, часы, случай, наказы на вечер, боты.
 * Правила и фазы не хранятся — их заново собирает SeasonBuilder. Объект, на который ссылаются
 * из двух мест (генератор случая у мира и у новичков), пишется один раз, дальше — ссылкой.
 */
final class SnapshotSerializer
{
    public const VERSION = 1;

    private const ENGINE = 'Poka\\Engine\\';
    private const OBJECT = '#';
    private const REF = '#ref';
    private const ENUM = '#enum';
    private const RANDOM = '#random';

    /** @var \SplObjectStorage<object, int> */
    private \SplObjectStorage $written;

    /** @var list<object> */
    private array $read = [];

    /** @return array<string, mixed> */
    public function snapshot(Game $game): array
    {
        if ([] !== $game->events()->drain()) {
            throw new \LogicException('Снимок берут между тиками, когда события уже разобраны.');
        }
        $this->written = new \SplObjectStorage();

        return [
            'version' => self::VERSION,
            'tick' => $game->clock()->tick(),
            'season' => $this->encode([
                'balance' => $game->balance(),
                'random' => $game->random(),
                'world' => $game->world(),
                'bands' => $game->bands(),
                'newcomers' => $game->newcomers(),
                'pending' => $game->pendingOrders(),
                'bots' => $game->bots(),
            ]),
        ];
    }

    /** @param array<mixed> $snapshot */
    public function restore(array $snapshot): Game
    {
        if (self::VERSION !== ($snapshot['version'] ?? null) || !\is_int($snapshot['tick'] ?? null)) {
            throw new \UnexpectedValueException('Снимок другой версии или испорчен.');
        }
        $this->read = [];
        $season = $this->decode($snapshot['season'] ?? null);
        $bands = \is_array($season) ? $season['bands'] ?? null : null;
        if (
            !\is_array($season)
            || !$season['balance'] instanceof Balance
            || !$season['random'] instanceof SeededRandom
            || !$season['world'] instanceof World
            || !\is_array($bands) || !array_is_list($bands) || array_filter($bands, static fn (mixed $band): bool => !$band instanceof Band)
            || !$season['newcomers'] instanceof Newcomers
            || !\is_array($season['pending'])
            || !(null === $season['bots'] || $season['bots'] instanceof Bots)
        ) {
            throw new \UnexpectedValueException('В снимке не хватает частей сезона.');
        }
        /** @var list<Band> $bands */
        $game = SeasonBuilder::assemble($season['balance'], $season['world'], $bands, $season['random'], $season['newcomers'], $snapshot['tick'], $season['bots']);
        foreach ($season['pending'] as $bandId => $order) {
            if (!\is_int($bandId) || !$order instanceof Order) {
                throw new \UnexpectedValueException('Наказ в снимке испорчен.');
            }
            $game->submitOrder($bandId, $order);
        }

        return $game;
    }

    public function toJson(Game $game): string
    {
        return json_encode($this->snapshot($game), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_UNICODE);
    }

    public function fromJson(string $json): Game
    {
        $snapshot = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($snapshot)) {
            throw new \UnexpectedValueException('Снимок — не объект JSON.');
        }

        return $this->restore($snapshot);
    }

    private function encode(mixed $value): mixed
    {
        if (null === $value || \is_scalar($value)) {
            return $value;
        }
        if (\is_array($value)) {
            if (isset($value[self::OBJECT]) || isset($value[self::REF]) || isset($value[self::ENUM]) || isset($value[self::RANDOM])) {
                throw new \LogicException('Ключ массива совпадает со служебной меткой снимка.');
            }

            return array_map($this->encode(...), $value);
        }
        if ($value instanceof \UnitEnum) {
            return [self::ENUM => $value::class, 'case' => $value->name];
        }
        if (!\is_object($value) || !str_starts_with($value::class, self::ENGINE)) {
            throw new \LogicException(\sprintf('В снимке бывают только объекты движка, а не %s.', get_debug_type($value)));
        }
        if ($this->written->contains($value)) {
            return [self::REF => $this->written[$value]];
        }
        $this->written[$value] = \count($this->written);
        if ($value instanceof SeededRandom) {
            return [self::RANDOM => $value->state()];
        }
        $props = [];
        foreach ((new \ReflectionObject($value))->getProperties() as $property) {
            if (!$property->isStatic()) {
                $props[$property->getName()] = $this->encode($property->getValue($value));
            }
        }

        return [self::OBJECT => $value::class, 'props' => $props];
    }

    private function decode(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (isset($value[self::REF])) {
            return $this->read[$value[self::REF]] ?? throw new \UnexpectedValueException('Ссылка в снимке ни на что не указывает.');
        }
        if (isset($value[self::ENUM])) {
            $enum = $this->engineClass($value[self::ENUM]);
            if (!enum_exists($enum) || !\is_string($value['case'] ?? null) || !\defined($enum.'::'.$value['case'])) {
                throw new \UnexpectedValueException('Значение в снимке испорчено.');
            }

            return \constant($enum.'::'.$value['case']);
        }
        if (isset($value[self::RANDOM])) {
            if (!\is_string($value[self::RANDOM])) {
                throw new \UnexpectedValueException('Генератор случая в снимке испорчен.');
            }

            return $this->read[] = SeededRandom::fromState($value[self::RANDOM]);
        }
        if (isset($value[self::OBJECT])) {
            $class = new \ReflectionClass($this->engineClass($value[self::OBJECT]));
            $object = $class->newInstanceWithoutConstructor();
            $this->read[] = $object;
            foreach (\is_array($value['props'] ?? null) ? $value['props'] : [] as $name => $prop) {
                $class->getProperty((string) $name)->setValue($object, $this->decode($prop));
            }

            return $object;
        }

        return array_map($this->decode(...), $value);
    }

    /** @return class-string */
    private function engineClass(mixed $name): string
    {
        if (!\is_string($name) || !str_starts_with($name, self::ENGINE) || !(class_exists($name) || enum_exists($name))) {
            throw new \UnexpectedValueException('В снимке чужой класс.');
        }

        return $name;
    }
}
