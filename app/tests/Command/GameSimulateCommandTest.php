<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\GameSimulateCommand;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GameSimulateCommandTest extends TestCase
{
    #[TestDox('game:simulate --seed проходит сезон ботов и называет победителя')]
    public function testOneSeason(): void
    {
        $tester = new CommandTester(new GameSimulateCommand());

        self::assertSame(Command::SUCCESS, $tester->execute(['--seed' => '46']));
        self::assertStringContainsString('победила дружина 0', $tester->getDisplay());
        self::assertStringContainsString('терпеливый', $tester->getDisplay());
    }

    #[TestDox('game:simulate --seasons печатает победы по стилям, находку столицы и профиль тика')]
    public function testManySeasons(): void
    {
        $tester = new CommandTester(new GameSimulateCommand());

        self::assertSame(Command::SUCCESS, $tester->execute(['--seasons' => '2']));
        $display = $tester->getDisplay();
        self::assertStringContainsString('случайный', $display);
        self::assertStringContainsString('вечер, наказы ботов', $display);
        self::assertMatchesRegularExpression('/2 сезонов за .* столицу нашли в \d+%/u', $display);
    }

    #[TestDox('game:simulate отвергает неверное число сезонов')]
    public function testRejectsBadSeasons(): void
    {
        self::assertSame(Command::INVALID, (new CommandTester(new GameSimulateCommand()))->execute(['--seasons' => '0']));
    }
}
