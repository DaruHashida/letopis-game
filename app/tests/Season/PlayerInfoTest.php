<?php

declare(strict_types=1);

namespace App\Tests\Season;

use App\Entity\Player;
use App\Recruitment\Recruitment;
use App\Season\GameService;
use App\Season\PlayerInfo;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('integration')]
final class PlayerInfoTest extends KernelTestCase
{
    private PlayerInfo $info;
    private Player $player;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->getConnection()->executeStatement('TRUNCATE game, player, outbox_message RESTART IDENTITY CASCADE');
        $games = self::getContainer()->get(GameService::class);
        $recruitment = self::getContainer()->get(Recruitment::class);
        $info = self::getContainer()->get(PlayerInfo::class);
        self::assertInstanceOf(GameService::class, $games);
        self::assertInstanceOf(Recruitment::class, $recruitment);
        self::assertInstanceOf(PlayerInfo::class, $info);
        $this->info = $info;
        $this->player = $recruitment->player(7, 7, 'Игрок');
    }

    #[TestDox('Без дружины — позвать в набор')]
    public function testNoBand(): void
    {
        self::assertStringStartsWith('Твоей дружины в идущем сезоне нет.', $this->info->report($this->player));
        self::assertStringStartsWith('Твоей дружины в идущем сезоне нет.', $this->info->map($this->player));
        self::assertSame('Сейчас ни один сезон не идёт.', $this->info->season($this->player));
    }

    #[TestDox('Первое утро: последнее донесение, выпуск, карта девять на девять, ход сезона')]
    public function testFirstMorning(): void
    {
        $games = self::getContainer()->get(GameService::class);
        $recruitment = self::getContainer()->get(Recruitment::class);
        self::assertInstanceOf(GameService::class, $games);
        self::assertInstanceOf(Recruitment::class, $recruitment);
        $id = $games->open(46, 6)->id();
        $recruitment->join($this->player, 'Всеволод');
        $start = new \DateTimeImmutable('2027-01-05 21:00');
        $games->start($id, $start);
        self::assertStringStartsWith('Донесений ещё не было', $this->info->report($this->player));

        $games->advance($id, $start->modify('+'.(66 * 6).' seconds'));

        self::assertStringStartsWith('Утро второго дня. Пишет воевода', $this->info->report($this->player));
        self::assertStringStartsWith('Утро второго дня.', $this->info->chronicle($this->player));
        $map = explode("\n", $this->info->map($this->player));
        self::assertSame(9, mb_strlen($map[0]));
        self::assertStringContainsString('🚩', implode('', \array_slice($map, 0, 9)));
        self::assertStringEndsWith('Север сверху.', $map[\count($map) - 1]);
        self::assertStringStartsWith('День 2 из 14.', $this->info->season($this->player));
    }
}
