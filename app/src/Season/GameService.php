<?php

declare(strict_types=1);

namespace App\Season;

use App\Chronicle\Chronicle;
use App\Chronicle\ChronicleState;
use App\Chronicle\ReleaseText;
use App\Entity\Band;
use App\Entity\BandTraceRecord;
use App\Entity\GameEventRecord;
use App\Entity\GameState;
use App\Entity\Report;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Engine\Game;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Psr\Log\LoggerInterface;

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
        return $this->em->wrapInTransaction(function () use ($seasonId, $now): Season {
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

            return $season;
        });
    }

    /** @return int сколько тиков прошло */
    public function advance(int $seasonId, \DateTimeImmutable $now): int
    {
        return $this->em->wrapInTransaction(function () use ($seasonId, $now): int {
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
                    $this->publish($season, $game, $chronicle, $stop);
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

    /** Выпуск канала и донесения дружинам в час $tick. */
    private function publish(Season $season, Game $game, ChronicleState $state, int $tick): void
    {
        $release = (new Chronicle($game, $this->history->at($game, $season->id(), $tick), $state))->release($tick);
        $this->em->persist(new Report($season, null, $tick, self::EDITION, ReleaseText::edition($release['edition'])));
        $kind = self::reportKind($tick);
        foreach ($this->em->getRepository(Band::class)->findBy(['season' => $season], ['number' => 'ASC']) as $band) {
            $report = $release['reports'][$band->number()] ?? null;
            if (null !== $report) {
                $this->em->persist(new Report($season, $band, $tick, $kind, ReleaseText::report($report)));
            }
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
