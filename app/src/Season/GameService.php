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
use App\Entity\BandTraceRecord;
use App\Entity\GameEventRecord;
use App\Entity\GameState;
use App\Entity\OutboxMessage;
use App\Entity\Report;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use App\Outbox\SendTelegram;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Engine\Game;
use Poka\Engine\Event\GameEvent;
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
                $stop = self::nextRelease($tick, $due);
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
        $release = (new Chronicle($game, $this->history->at($game, $season->id(), $tick), $state))->release($tick);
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
                $outbox[] = $this->outbox($band->player()->chatId(), $text);
            }
        }

        return $outbox;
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

    private function outbox(int $chatId, string $text): OutboxMessage
    {
        $message = new OutboxMessage($chatId, $text, null, $this->clock->now());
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
            20 => 'вечер',
            default => throw new \LogicException("Тик {$tick} — не час выпуска."),
        };
    }

    /** Ближний выпуск после тика $tick, но не дальше $due. */
    private static function nextRelease(int $tick, int $due): int
    {
        for ($t = $tick + 1; $t < $due; ++$t) {
            if (null !== Chronicle::releaseHour($t)) {
                return $t;
            }
        }

        return $due;
    }

    private static function record(Season $season, GameEvent $event): GameEventRecord
    {
        $data = $event->payload();
        $band = $data['band'] ?? null;

        return new GameEventRecord($season, $event->tick(), $event->type()->value, \is_int($band) ? $band : null, $data);
    }
}
