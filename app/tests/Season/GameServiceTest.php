<?php

declare(strict_types=1);

namespace App\Tests\Season;

use App\Chronicle\ReleaseText;
use App\Entity\GameEventRecord;
use App\Entity\GameState;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use App\Season\AdvanceGame;
use App\Season\AdvanceGameHandler;
use App\Season\GameService;
use App\Season\SeasonSetup;
use App\Tests\Chronicle\ChronicleDump;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;

#[Group('integration')]
final class GameServiceTest extends KernelTestCase
{
    private const SEED = 45;
    private const SECONDS_PER_TICK = 10;

    private EntityManagerInterface $em;
    private GameService $games;
    private \DateTimeImmutable $start;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::service(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE game, player RESTART IDENTITY CASCADE');
        $this->games = self::service(GameService::class);
        $this->start = new \DateTimeImmutable('2027-01-05 21:00:00+03:00');
    }

    #[TestDox('Сезон доходит до тика, положенного по часам; снимок, тик и события сохраняются')]
    public function testAdvancesToDueTick(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();

        self::assertSame(30, $this->games->advance($id, $this->at(305)));
        self::assertSame(0, $this->games->advance($id, $this->at(309)));

        $this->em->clear();
        $season = $this->em->find(Season::class, $id);
        $state = $this->em->find(GameState::class, $id);
        self::assertSame(30, $season?->tick());
        self::assertSame(2, $state?->version());
        self::assertSame(30, (new SnapshotSerializer())->fromJson($state->state())->clock()->tick());
        self::assertGreaterThan(0, $this->em->getRepository(GameEventRecord::class)->count(['season' => $season]));
    }

    #[TestDox('Сезон, что шёл рывками через базу, приходит туда же, куда без остановок')]
    public function testSeasonFromDatabaseMatchesStraightRun(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();
        foreach ([7, 144, 145, 400, 1000] as $tick) {
            $this->games->advance($id, $this->atTick($tick));
            $this->em->clear();
        }

        $straight = SeasonSetup::build(new Balance(), self::SEED, SeasonSetup::bots(self::SEED));
        $events = \count($straight->advanceTo(1000));
        $restored = (new SnapshotSerializer())->fromJson((string) $this->em->find(GameState::class, $id)?->state());

        self::assertSame($events, $this->em->getRepository(GameEventRecord::class)->count([]));
        self::assertSame((new SnapshotSerializer())->toJson($straight), (new SnapshotSerializer())->toJson($restored));
    }

    #[TestDox('Летопись, что писалась рывками по базе, та же, что без остановок: выпуск, потом донесения по порядку дружин')]
    public function testChronicleFromDatabaseMatchesStraightRun(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();
        foreach ([66, 70, 139, 400] as $tick) {
            $this->games->advance($id, $this->atTick($tick));
            $this->em->clear();
        }

        $expected = [];
        foreach (ChronicleDump::releases(self::SEED) as $tick => $release) {
            if ($tick > 400) {
                break;
            }
            $expected[] = [$tick, null, 'выпуск', ReleaseText::edition($release['edition'])];
            $kind = GameService::reportKind($tick);
            foreach ($release['reports'] as $band => $report) {
                $expected[] = [$tick, $band, $kind, ReleaseText::report($report)];
            }
        }
        $stored = $this->em->getConnection()->fetchAllNumeric(
            'SELECT r.tick, b.number, r.kind, r.text FROM report r LEFT JOIN band b ON b.id = r.band_id WHERE r.game_id = ? ORDER BY r.id',
            [$id],
        );

        self::assertSame($expected, $stored);
    }

    #[TestDox('Последний тик сезона заканчивает его')]
    public function testFinishes(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();

        $this->games->advance($id, $this->at(100_000));

        $this->em->clear();
        self::assertSame(SeasonStatus::Finished, $this->em->find(Season::class, $id)?->status());
        self::assertSame([], $this->games->due($this->at(200_000)));
    }

    #[TestDox('В очередь встают только сезоны, отставшие от часов')]
    public function testDue(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();

        self::assertSame([], $this->games->due($this->at(9)));
        self::assertSame([$id], $this->games->due($this->at(10)));
    }

    #[TestDox('Снимок, что успел записать другой, не затирается: версия не сходится')]
    public function testStaleSnapshotIsRejected(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();
        $state = $this->em->find(GameState::class, $id);
        $this->em->getConnection()->executeStatement('UPDATE game_state SET version = version + 1 WHERE game_id = ?', [$id]);

        $state?->replace(1, '{}', SeasonSetup::chronicle(self::SEED));
        $this->expectException(OptimisticLockException::class);
        $this->em->flush();
    }

    #[TestDox('Пока сезон занят другим воркером, тик не делается')]
    public function testLockedSeasonIsSkipped(): void
    {
        $id = $this->games->create(self::SEED, self::SECONDS_PER_TICK, $this->start)->id();
        $locks = self::service(LockFactory::class);
        $held = $locks->createLock('season-'.$id);
        self::assertTrue($held->acquire());
        $handler = new AdvanceGameHandler($this->games, $locks, new MockClock($this->at(100)));

        $handler(new AdvanceGame($id));
        $this->em->clear();
        self::assertSame(0, $this->em->find(Season::class, $id)?->tick());

        $held->release();
        $handler(new AdvanceGame($id));
        $this->em->clear();
        self::assertSame(10, $this->em->find(Season::class, $id)?->tick());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);

        return $service instanceof $class ? $service : throw new \LogicException("Нет сервиса {$class}.");
    }

    private function at(int $seconds): \DateTimeImmutable
    {
        return $this->start->modify("+{$seconds} seconds");
    }

    /** Когда сезон доходит до тика $tick: окно наказа с 20:00 до 21:00 идёт по 20 секунд на тик. */
    private function atTick(int $tick): \DateTimeImmutable
    {
        $inDay = $tick % 144;

        return $this->at(intdiv($tick, 144) * (138 * self::SECONDS_PER_TICK + 6 * 20) + min($inDay, 138) * self::SECONDS_PER_TICK + max(0, $inDay - 138) * 20);
    }
}
