<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Band\Person;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotKit;
use Poka\Engine\Bot\Bots;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Order\InvalidOrder;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\World\World;

/**
 * Сезон целиком: мир, дружины, часы, случай и журнал. Приложение говорит с движком через него.
 */
final class Game
{
    /** @var array<int, Order> id дружины → наказ, что вступит в силу в ближайшие 21:00 */
    private array $pending = [];

    /** @var list<BandTrace> */
    private array $trace = [];

    /** @param list<Band> $bands по id, id — номер в списке */
    public function __construct(
        private readonly Balance $balance,
        private readonly World $world,
        private readonly array $bands,
        private readonly Clock $clock,
        private readonly RandomSource $random,
        private readonly EventLog $events,
        private readonly TickRunner $runner,
        private readonly OrderValidator $validator,
        private readonly Newcomers $newcomers,
        private readonly ?Bots $bots = null,
    ) {
    }

    public function balance(): Balance
    {
        return $this->balance;
    }

    public function world(): World
    {
        return $this->world;
    }

    /** @return list<Band> */
    public function bands(): array
    {
        return $this->bands;
    }

    public function band(int $id): Band
    {
        return $this->bands[$id] ?? throw new \OutOfRangeException(\sprintf('Дружины %d нет.', $id));
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    public function random(): RandomSource
    {
        return $this->random;
    }

    /** Те, кто приходит в дружины: снимок сезона хранит, чьи имена уже заняты. */
    public function newcomers(): Newcomers
    {
        return $this->newcomers;
    }

    public function bots(): ?Bots
    {
        return $this->bots;
    }

    /** @return array<int, Order> id дружины → наказ, что ещё не вступил в силу */
    public function pendingOrders(): array
    {
        return $this->pending;
    }

    public function events(): EventLog
    {
        return $this->events;
    }

    /**
     * Наказ вступит в силу в ближайшие 21:00; до тех пор его можно заменить.
     *
     * @throws InvalidOrder
     */
    public function submitOrder(int $bandId, Order $order): void
    {
        $this->validator->check($order, $this->band($bandId));
        $this->pending[$bandId] = $order;
    }

    /** Наказ бота на эти 21:00 — по тем же правилам, что у игрока; у дружины игрока — null. */
    public function botOrder(Band $band): ?Order
    {
        $order = $this->bots?->order($band, $this->world, $this->balance, $this->clock->day());
        if (null !== $order) {
            try {
                $this->validator->check($order, $band);
            } catch (InvalidOrder $e) {
                throw new \LogicException(\sprintf('Бот дружины %d отдал негодный наказ: %s', $band->id(), $e->getMessage()), previous: $e);
            }
        }

        return $order;
    }

    /** Первый наказ игрока, пока он не отдал своего; известных леса и деревни нет — null. */
    public function firstOrder(Band $band): ?Order
    {
        return (new BotKit())->firstOrder(new BandView($band, $this->world, $this->balance, $this->clock->day()));
    }

    public function takeOrder(int $bandId): ?Order
    {
        $order = $this->pending[$bandId] ?? null;
        unset($this->pending[$bandId]);

        return $order;
    }

    /** @return list<GameEvent> события всех пройденных тиков */
    public function advanceTo(int $tick): array
    {
        $tick = min($tick, $this->balance->seasonTicks());
        while ($this->clock->tick() < $tick) {
            $this->record($this->runner->tick($this));
        }

        return $this->events->drain();
    }

    /** @return list<BandTrace> дружины в конце каждого пройденного тика, с прошлого раза */
    public function drainTrace(): array
    {
        $trace = $this->trace;
        $this->trace = [];

        return $trace;
    }

    public function isOver(): bool
    {
        return $this->clock->isSeasonOver();
    }

    /** Победитель: при найденной столице — по славе, иначе — кто больше клеток обошёл; дальше по серебру и id. */
    public function winner(): Band
    {
        $found = $this->world->capital()->isFound();
        $best = $this->bands[0];
        foreach ($this->bands as $band) {
            if (self::score($band, $found) > self::score($best, $found)) {
                $best = $band;
            }
        }

        return $best;
    }

    private function record(TickContext $ctx): void
    {
        $holder = $this->world->capital()->holderId();
        foreach ($this->bands as $band) {
            $motive = $ctx->motiveOf($band->id());
            $this->trace[] = new BandTrace(
                $ctx->tick,
                $band->id(),
                $band->activity(),
                $band->scouting(),
                $band->pos(),
                array_map(static fn (Person $person): string => $person->name(), $band->people()),
                $holder === $band->id(),
                $band->isStealthy(),
                $motive,
                Motive::Order === $motive ? $band->plan()?->index() : null,
            );
        }
    }

    /** @return array{int, float} */
    private static function score(Band $band, bool $capitalFound): array
    {
        return [$capitalFound ? $band->glory()->total() : \count($band->knowledge()->visits()), $band->silver()];
    }
}
