<?php

declare(strict_types=1);

namespace App\Tests\Recruitment;

use App\Entity\Band;
use App\Entity\GameState;
use App\Entity\Player;
use App\Outbox\SendTelegram;
use App\Recruitment\Recruitment;
use App\Season\GameService;
use App\Season\SeasonSetup;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('integration')]
final class RecruitmentTest extends KernelTestCase
{
    private const SEED = 46;

    private EntityManagerInterface $em;
    private Recruitment $recruitment;
    private GameService $games;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::service(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE game, player, outbox_message RESTART IDENTITY CASCADE');
        $this->recruitment = self::service(Recruitment::class);
        $this->games = self::service(GameService::class);
    }

    #[TestDox('Без набора записаться некуда')]
    public function testNoSeasonToJoin(): void
    {
        self::assertStringStartsWith('Набора сейчас нет', $this->recruitment->join($this->player(1), 'Всеволод'));
    }

    #[TestDox('Имя князя: 2–20 русских букв, с большой буквы; занятое в сезоне — нельзя, хоть и другими буквами')]
    public function testPrinceName(): void
    {
        $this->games->open(self::SEED, 6);

        self::assertStringStartsWith('Как зовут твоего князя?', $this->recruitment->join($this->player(1), ''));
        self::assertStringStartsWith('Как зовут твоего князя?', $this->recruitment->join($this->player(1), 'Vsevolod'));
        self::assertStringStartsWith('Как зовут твоего князя?', $this->recruitment->join($this->player(1), 'Я'));
        self::assertStringStartsWith('Князь Всеволод записан', $this->recruitment->join($this->player(1), 'всеволод'));
        self::assertStringStartsWith('Князь Всеволод в этом сезоне уже есть', $this->recruitment->join($this->player(2), 'ВСЕВОЛОД'));
    }

    #[TestDox('Один игрок — одна дружина в сезоне')]
    public function testOneBandPerPlayer(): void
    {
        $this->games->open(self::SEED, 6);
        $this->recruitment->join($this->player(1), 'Всеволод');

        self::assertStringStartsWith('Ты уже в наборе: князь Всеволод', $this->recruitment->join($this->player(1), 'Мстислав'));
        self::assertSame(1, $this->em->getRepository(Band::class)->count([]));
    }

    #[TestDox('Записались двое — места по жребию, остальные шесть занимают боты; бот уступает имя игроку')]
    public function testStartFillsWithBots(): void
    {
        $id = $this->games->open(self::SEED, 6)->id();
        $this->recruitment->join($this->player(1), 'Всеволод');
        $this->recruitment->join($this->player(2), 'Олег');

        $this->games->start($id, new \DateTimeImmutable('2027-01-05 21:00'));
        $this->em->clear();

        $seats = SeasonSetup::seats(self::SEED, 2);
        $bands = $this->em->getRepository(Band::class)->findBy([], ['number' => 'ASC']);
        self::assertCount(8, $bands);
        self::assertSame('Всеволод', $bands[$seats[0]]->princeName());
        self::assertSame('Олег', $bands[$seats[1]]->princeName());
        self::assertNull($bands[$seats[0]]->botStyle());
        self::assertSame(6, \count(array_filter($bands, static fn (Band $band): bool => null !== $band->botStyle())));
        $princes = array_map(static fn (Band $band): string => $band->princeName(), $bands);
        self::assertSame($princes, array_values(array_unique($princes)));

        $game = (new SnapshotSerializer())->fromJson($this->em->find(GameState::class, $id)?->state() ?? '');
        foreach ($bands as $band) {
            self::assertSame($band->princeName(), $game->band($band->number())->prince());
        }
    }

    #[TestDox('Людей девять — дружин девять, ботов нет, карта больше')]
    public function testMorePeopleThanEight(): void
    {
        $id = $this->games->open(self::SEED, 6)->id();
        foreach (['Всеволод', 'Мстислав', 'Ярослав', 'Добрыня', 'Илья', 'Никита', 'Фома', 'Кузьма', 'Демид'] as $i => $name) {
            $this->recruitment->join($this->player($i + 1), $name);
        }

        $this->games->start($id, new \DateTimeImmutable('2027-01-05 21:00'));

        $game = (new SnapshotSerializer())->fromJson($this->em->find(GameState::class, $id)?->state() ?? '');
        self::assertCount(9, $game->bands());
        self::assertSame(28, $game->balance()->mapSize);
        self::assertSame(9, $this->em->getRepository(Band::class)->count([]));
        self::assertSame(9, $this->em->getRepository(Band::class)->count(['botStyle' => null]));
    }

    #[TestDox('Старт и первое утро: игроку — стартовое сообщение с первым наказом и донесение, в канал — начало и выпуск; всё через outbox')]
    public function testMessagesGoThroughOutbox(): void
    {
        $id = $this->games->open(self::SEED, 6, -100500)->id();
        $this->recruitment->join($this->player(1), 'Всеволод');
        $start = new \DateTimeImmutable('2027-01-05 21:00');

        $this->games->start($id, $start);
        $this->games->advance($id, $start->modify('+'.(66 * 6).' seconds'));

        $rows = $this->em->getConnection()->fetchAllAssociative('SELECT id, chat_id, text FROM outbox_message ORDER BY id');
        self::assertSame([1001, -100500, -100500, 1001], array_column($rows, 'chat_id'));
        self::assertStringStartsWith('Сезон начался. Ты — князь Всеволод.', $rows[0]['text']);
        self::assertStringContainsString('Этой ночью дружина идёт по первому наказу:', $rows[0]['text']);
        self::assertStringContainsString('Нрав: твёрдо.', $rows[0]['text']);
        self::assertStringStartsWith('Начался новый сезон.', $rows[1]['text']);
        self::assertStringContainsString('Всеволод', $rows[1]['text']);

        $transport = self::getContainer()->get('messenger.transport.telegram');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertSame(
            array_column($rows, 'id'),
            array_map(static fn (Envelope $envelope): int => $envelope->getMessage() instanceof SendTelegram ? $envelope->getMessage()->outboxId : 0, $transport->getSent()),
        );
    }

    #[TestDox('Мест шестнадцать: семнадцатому отказ')]
    public function testSeasonIsFull(): void
    {
        $season = $this->games->open(self::SEED, 6);
        for ($i = 1; $i <= Recruitment::MAX_PLAYERS; ++$i) {
            $this->em->persist(new Band($season, null, 'Князь'.str_repeat('а', $i), player: $this->player($i)));
        }
        $this->em->flush();

        self::assertStringStartsWith('В этом сезоне мест больше нет', $this->recruitment->join($this->player(17), 'Всеволод'));
    }

    #[TestDox('Записывают в ближний сезон в наборе; начатый сезон снова не запустить')]
    public function testJoinNearestOpenSeason(): void
    {
        $first = $this->games->open(self::SEED, 6);
        $this->games->open(self::SEED + 1, 6);
        $this->recruitment->join($this->player(1), 'Всеволод');

        self::assertSame($first->id(), $this->em->getRepository(Band::class)->findOneBy([])?->season()->id());

        $this->games->start($first->id(), new \DateTimeImmutable('2027-01-05 21:00'));
        $this->expectException(\LogicException::class);
        $this->games->start($first->id(), new \DateTimeImmutable('2027-01-05 21:00'));
    }

    private function player(int $id): Player
    {
        return $this->recruitment->player(1000 + $id, 1000 + $id, 'Игрок');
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
}
