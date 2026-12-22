<?php

declare(strict_types=1);

namespace App\Season;

use App\Entity\Band;
use App\Entity\GameEventRecord;
use App\Entity\GameState;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Psr\Log\LoggerInterface;

/**
 * Сезон в базе: создать, довести до положенного тика. Снимок, события и тик пишутся одной транзакцией.
 */
final readonly class GameService
{
    public function __construct(
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    /** Новый сезон из одних ботов; идёт с этого часа. */
    public function create(int $seed, int $secondsPerTick, \DateTimeImmutable $now): Season
    {
        $bots = SeasonSetup::bots($seed);
        $game = SeasonSetup::build(new Balance(), $seed, $bots);
        $season = new Season($seed, $secondsPerTick);
        $season->start($now);
        $this->em->wrapInTransaction(function () use ($season, $game, $bots): void {
            $this->em->persist($season);
            foreach ($game->bands() as $band) {
                $this->em->persist(new Band($season, $band->id(), $band->prince(), $bots[$band->id()]->name()));
            }
            $this->em->persist(new GameState($season, $game->clock()->tick(), (new SnapshotSerializer())->toJson($game)));
        });

        return $season;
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
            $from = $game->clock()->tick();
            $events = $game->advanceTo($season->dueTick($now));
            if ($game->clock()->tick() === $from) {
                return 0;
            }
            foreach ($events as $event) {
                $this->em->persist(self::record($season, $event));
            }
            $state->replace($game->clock()->tick(), $serializer->toJson($game));
            $season->reach($game->clock()->tick(), $game->isOver());
            $this->logger->info('Сезон {season}: тики {from}–{to}, событий {events}.', [
                'season' => $seasonId,
                'from' => $from,
                'to' => $game->clock()->tick(),
                'events' => \count($events),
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

    private static function record(Season $season, GameEvent $event): GameEventRecord
    {
        $data = $event->payload();
        $band = $data['band'] ?? null;

        return new GameEventRecord($season, $event->tick(), $event->type()->value, \is_int($band) ? $band : null, $data);
    }
}
