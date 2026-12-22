<?php

declare(strict_types=1);

namespace App\Season;

use App\Chronicle\Chronicle;
use App\Chronicle\ChronicleState;
use App\Chronicle\History;
use App\Chronicle\OrderWords;
use App\Chronicle\Places;
use App\Chronicle\ReleaseText;
use App\Entity\Band;
use App\Entity\BandOrder;
use App\Entity\BandTraceRecord;
use App\Entity\GameEventRecord;
use App\Entity\GameState;
use App\Entity\OrderDraft;
use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use App\Order\Dialog\DialogContext;
use App\Order\Dialog\IdeasStage;
use App\Order\Dialog\OrderDialog;
use App\Order\IdeaCards;
use App\Order\OrderCodec;
use App\Outbox\SendTelegram;
use App\Telegram\CallbackHandler;
use App\Telegram\Keyboard;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\OrderAdvisor;
use Poka\Engine\Bot\PlanIdea;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Engine\Game;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Order\InvalidOrder;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Сезон в базе: создать, довести до положенного тика. В час выпуска пишется летопись — по тому, что было к этому часу.
 * Снимок, события, журнал тиков, летопись и тик пишутся одной транзакцией.
 */
final readonly class GameService
{
    private const EDITION = 'выпуск';
    private const EVENING = 'вечер';
    private const TICKS_PER_DAY = 144;
    /** Тик дня, когда бьёт 20:40. */
    private const REMIND = 142;

    public function __construct(
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private HistoryRepository $history,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /** Новый сезон в наборе (ФТ-03): люди записываются, пока его не запустят. */
    public function open(int $seed, int $secondsPerTick, ?int $channelId = null): Season
    {
        $season = new Season($seed, $secondsPerTick, $channelId);
        $this->em->persist($season);
        $this->em->flush();

        return $season;
    }

    /** Новый сезон из одних ботов; идёт с этого часа. */
    public function create(int $seed, int $secondsPerTick, \DateTimeImmutable $now): Season
    {
        $season = $this->open($seed, $secondsPerTick);
        $this->start($season->id(), $now);

        return $season;
    }

    /**
     * Запустить сезон из набора: места людей — по жребию, пустые занимают боты, мир строится по сиду.
     * Сезон идёт с этого часа.
     */
    public function start(int $seasonId, \DateTimeImmutable $now): Season
    {
        $outbox = [];
        $season = $this->em->wrapInTransaction(function () use ($seasonId, $now, &$outbox): Season {
            $season = $this->em->find(Season::class, $seasonId) ?? throw new \InvalidArgumentException("Нет сезона {$seasonId}.");
            $people = $this->em->getRepository(Band::class)->findBy(['season' => $season], ['id' => 'ASC']);
            $seats = SeasonSetup::seats($season->seed(), \count($people));
            $princes = [];
            foreach ($people as $i => $band) {
                $band->seat($seats[$i]);
                $princes[$seats[$i]] = $band->princeName();
            }
            $bots = array_diff_key(SeasonSetup::bots($season->seed()), $princes);
            $game = SeasonSetup::build(SeasonSetup::balance(\count($people)), $season->seed(), $bots, $princes);
            foreach ($bots as $number => $style) {
                $this->em->persist(new Band($season, $number, $game->band($number)->prince(), $style->name()));
            }
            $season->start($now);
            $this->em->persist(new GameState($season, $game->clock()->tick(), (new SnapshotSerializer())->toJson($game), SeasonSetup::chronicle($season->seed())->toArray()));
            $outbox = $this->announceStart($season, $game, $people);

            return $season;
        });
        $this->send($outbox);

        return $season;
    }

    /** @return int сколько тиков прошло */
    public function advance(int $seasonId, \DateTimeImmutable $now): int
    {
        $outbox = [];
        $ticks = $this->em->wrapInTransaction(function () use ($seasonId, $now, &$outbox): int {
            $season = $this->em->find(Season::class, $seasonId);
            $state = $this->em->find(GameState::class, $seasonId);
            if (null === $season || null === $state || SeasonStatus::Running !== $season->status()) {
                return 0;
            }
            $serializer = new SnapshotSerializer();
            $game = $serializer->fromJson($state->state());
            $chronicle = $state->chronicle();
            $from = $game->clock()->tick();
            $due = $season->dueTick($now);
            $events = 0;
            // До каждого выпуска — отдельно: летопись пишется по тому, что было к его часу.
            while ($game->clock()->tick() < $due && !$game->isOver()) {
                $tick = $game->clock()->tick();
                if (0 === $tick % self::TICKS_PER_DAY) {
                    $this->submitOrders($season, $game, intdiv($tick, self::TICKS_PER_DAY));
                }
                $stop = self::nextStop($tick, $due);
                $rows = array_map(static fn (GameEvent $event): GameEventRecord => self::record($season, $event), $game->advanceTo($stop));
                $events += \count($rows);
                foreach ($game->drainTrace() as $row) {
                    $rows[] = BandTraceRecord::of($season, $row);
                }
                $this->write($rows);
                if ($game->clock()->tick() === $tick) {
                    break;
                }
                if ($game->clock()->tick() === $stop && null !== Chronicle::releaseHour($stop)) {
                    array_push($outbox, ...$this->publish($season, $game, $chronicle, $stop));
                }
                if ($game->clock()->tick() === $stop && self::REMIND === $stop % self::TICKS_PER_DAY) {
                    array_push($outbox, ...$this->remind($season, OrderDialog::orderDay($stop)));
                }
            }
            if ($game->clock()->tick() === $from) {
                return 0;
            }
            $state->replace($game->clock()->tick(), $serializer->toJson($game), $chronicle);
            $season->reach($game->clock()->tick(), $game->isOver());
            $this->logger->info('Сезон {season}: тики {from}–{to}, событий {events}.', [
                'season' => $seasonId,
                'from' => $from,
                'to' => $game->clock()->tick(),
                'events' => $events,
            ]);

            return $game->clock()->tick() - $from;
        });
        $this->send($outbox);

        return $ticks;
    }

    /** @return list<int> сезоны, что отстали от часов */
    public function due(\DateTimeImmutable $now): array
    {
        $due = [];
        foreach ($this->em->getRepository(Season::class)->findBy(['status' => SeasonStatus::Running]) as $season) {
            if ($season->dueTick($now) > $season->tick()) {
                $due[] = $season->id();
            }
        }

        return $due;
    }

    /**
     * Записать и отпустить: догоняя сезон, воркер пишет десятки тысяч строк, и держать их в памяти Doctrine незачем.
     *
     * @param list<object> $rows
     */
    private function write(array $rows): void
    {
        foreach ($rows as $row) {
            $this->em->persist($row);
        }
        $this->em->flush();
        foreach ($rows as $row) {
            $this->em->detach($row);
        }
    }

    /**
     * Выпуск канала и донесения дружинам в час $tick. Людям и в канал они уходят через outbox.
     *
     * @return list<OutboxMessage>
     */
    private function publish(Season $season, Game $game, ChronicleState $state, int $tick): array
    {
        $history = $this->history->at($game, $season->id(), $tick);
        $release = (new Chronicle($game, $history, $state))->release($tick);
        $edition = ReleaseText::edition($release['edition']);
        $this->em->persist(new Report($season, null, $tick, self::EDITION, $edition));
        $outbox = null === $season->channelId() ? [] : [$this->outbox($season->channelId(), $edition)];
        $kind = self::reportKind($tick);
        foreach ($this->em->getRepository(Band::class)->findBy(['season' => $season], ['number' => 'ASC']) as $band) {
            $report = $release['reports'][$band->number()] ?? null;
            if (null === $report) {
                continue;
            }
            $text = ReleaseText::report($report);
            $this->em->persist(new Report($season, $band, $tick, $kind, $text));
            if (null !== $band->player()) {
                $outbox[] = $this->outbox($band->player()->chatId(), $text, new Keyboard(CallbackHandler::REPORT_BUTTONS));
                if (self::EVENING === $kind && !$game->band($band->number())->isEmpty()) {
                    $outbox[] = $this->ideas($season, $band, $game, $history, $tick);
                }
            }
        }

        return $outbox;
    }

    /**
     * Вечером, следом за донесением, — замыслы на завтра (правило 24): черновик начинается с них заново.
     */
    private function ideas(Season $season, Band $band, Game $game, History $history, int $tick): OutboxMessage
    {
        $engine = $game->band($band->number());
        $view = new BandView($engine, $game->world(), $game->balance(), $game->clock()->day());
        // У замыслов свой случай — от сезона, часа и дружины: случай мира от них не сдвигается.
        $random = SeededRandom::fromSeed($season->seed() * 100_000 + $tick * 16 + $engine->id());
        $ideas = (new OrderAdvisor())->advise($view, PublicInfo::of($game->world()), IdeaCards::sightings($history, $engine->id()), $tick, $random);
        $yesterday = OrderDialog::yesterday($game, $engine);
        $draft = $this->em->find(OrderDraft::class, $band);
        if (null === $draft) {
            $draft = new OrderDraft($band, 0, [], Nrav::Quiet->value, IdeasStage::NAME, $this->clock->now());
            $this->em->persist($draft);
        }
        $draft->restart(
            OrderDialog::orderDay($tick),
            OrderCodec::encode($yesterday->steps ?? []),
            ($yesterday->nrav ?? Nrav::Quiet)->value,
            IdeasStage::NAME,
            array_map(static fn (PlanIdea $idea): array => ['title' => IdeaCards::TITLES[$idea->kind->value], 'steps' => OrderCodec::encode($idea->steps)], $ideas),
            (new IdeaCards($game, $view, $tick))->text($ideas),
            $this->clock->now(),
        );
        $screen = (new IdeasStage())->screen(new DialogContext($draft, $game, $engine, new Places($game, $history)));

        return $this->outbox($band->player()?->chatId() ?? throw new \LogicException('Замыслы — только людям.'), $screen->text, $screen->keyboard($draft->revision()));
    }

    /**
     * Старт сезона (ФТ-03): каждому человеку — где стоит и по какому наказу дружина идёт этой ночью; каналу — кто вышел.
     *
     * @param list<Band> $people
     *
     * @return list<OutboxMessage>
     */
    private function announceStart(Season $season, Game $game, array $people): array
    {
        $places = new Places($game, new History([], []));
        $outbox = [];
        foreach ($people as $band) {
            $engine = $game->band($band->number());
            $order = $game->firstOrder($engine);
            $outbox[] = $this->outbox($band->player()?->chatId() ?? throw new \LogicException('Записался не человек.'), \sprintf(
                "Сезон начался. Ты — князь %s. Дружина стоит %s: людей %d, серебра %d.\n\n%s\n\nНаказ на следующие сутки отдают до 21:00. Первое донесение воевода пришлёт в 8:00.",
                $band->princeName(),
                $places->place($engine->pos(), $engine->id(), 0),
                $engine->size(),
                (int) $engine->silver(),
                null === $order
                    ? 'Наказа на эту ночь нет: воевода поведёт дружину сам.'
                    : "Этой ночью дружина идёт по первому наказу:\n".OrderWords::order($places, $engine->id(), 0, $order),
            ));
        }
        if (null !== $season->channelId()) {
            $princes = array_map(static fn ($band): string => $band->prince(), $game->bands());
            $outbox[] = $this->outbox($season->channelId(), 'Начался новый сезон. В тёмную землю вышли дружины князей: '.implode(', ', $princes).'. Первый выпуск летописи — в 8:00.');
        }

        return $outbox;
    }

    private function outbox(int $chatId, string $text, ?Keyboard $keyboard = null): OutboxMessage
    {
        $message = new OutboxMessage($chatId, $text, $keyboard?->toArray(), $this->clock->now());
        $this->em->persist($message);

        return $message;
    }

    /**
     * Письма на отправку — после коммита: падение отправки не откатит тик, а откат тика не пошлёт письма (ТЗ 9.4).
     *
     * @param list<OutboxMessage> $outbox
     */
    private function send(array $outbox): void
    {
        foreach ($outbox as $message) {
            $this->bus->dispatch(new SendTelegram($message->id() ?? throw new \LogicException('Письмо не сохранено.')));
        }
    }

    /** Вид донесения по часу выпуска: утро, полдень, вечер. */
    public static function reportKind(int $tick): string
    {
        return match (Chronicle::releaseHour($tick)) {
            8 => 'утро',
            14 => 'полдень',
            20 => self::EVENING,
            default => throw new \LogicException("Тик {$tick} — не час выпуска."),
        };
    }

    /** Ближний после тика $tick час, когда сезону есть что делать помимо тика: выпуск, напоминание, 21:00; но не дальше $due. */
    private static function nextStop(int $tick, int $due): int
    {
        for ($t = $tick + 1; $t < $due; ++$t) {
            if (null !== Chronicle::releaseHour($t) || \in_array($t % self::TICKS_PER_DAY, [0, self::REMIND], true)) {
                return $t;
            }
        }

        return $due;
    }

    /** Наказы, что люди отдали к этим 21:00, — движку; у каждой дружины в силе последний отданный. */
    private function submitOrders(Season $season, Game $game, int $day): void
    {
        foreach ($this->orders($season, $day) as $order) {
            try {
                $game->submitOrder($order->band()->number(), new Order(Nrav::from($order->nrav()), OrderCodec::decode($order->steps())));
            } catch (InvalidOrder $e) {
                $this->logger->warning('Наказ дружины {band} не принят: {reason}', ['band' => $order->band()->number(), 'reason' => $e->getMessage()]);
            }
        }
    }

    /** @return list<BandOrder> наказы людей к 21:00 суток $day, по порядку отдачи */
    private function orders(Season $season, int $day): array
    {
        /* @var list<BandOrder> */
        return $this->em->createQuery('SELECT o FROM '.BandOrder::class.' o JOIN o.band b WHERE b.season = :season AND o.day = :day ORDER BY o.id')
            ->setParameters(['season' => $season, 'day' => $day])
            ->getResult();
    }

    /**
     * За 15 игровых минут до 21:00 (ФТ-05) — тем, кто наказа ещё не отдал. Тик — десять минут, так что напоминаем в 20:40.
     *
     * @return list<OutboxMessage>
     */
    private function remind(Season $season, int $day): array
    {
        $given = [];
        foreach ($this->orders($season, $day) as $order) {
            $given[$order->band()->number()] = true;
        }
        $outbox = [];
        foreach ($this->em->getRepository(Band::class)->findBy(['season' => $season], ['number' => 'ASC']) as $band) {
            if (null !== $band->player() && !isset($given[$band->number()])) {
                $outbox[] = $this->outbox($band->player()->chatId(), "Скоро 21:00. Наказа на завтра ты не отдал — дружина пойдёт по вчерашнему.\nОтдать наказ: /nakaz");
            }
        }

        return $outbox;
    }

    private static function record(Season $season, GameEvent $event): GameEventRecord
    {
        $data = $event->payload();
        $band = $data['band'] ?? null;

        return new GameEventRecord($season, $event->tick(), $event->type()->value, \is_int($band) ? $band : null, $data);
    }
}
