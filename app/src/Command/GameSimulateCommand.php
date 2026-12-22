<?php

declare(strict_types=1);

namespace App\Command;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\SeasonBuilder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('game:simulate', 'Прогоняет сезон по сиду от первого тика до последнего')]
final class GameSimulateCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Сид мира', '46');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $seed = filter_var($input->getOption('seed'), \FILTER_VALIDATE_INT);
        if (false === $seed) {
            $io->error('Сид — целое число.');

            return Command::INVALID;
        }

        $balance = new Balance();
        $game = SeasonBuilder::build($balance, $seed);
        $started = hrtime(true);
        $rows = [];
        for ($day = 1; $day <= $balance->days; ++$day) {
            $rows[] = [$day, \count($game->advanceTo($day * $balance->ticksPerDay))];
        }
        $seconds = (hrtime(true) - $started) / 1e9;

        $io->table(['Сутки', 'Событий'], $rows);
        $io->table(
            ['Дружина', 'Людей', 'Слава', 'Серебро'],
            array_map(static fn (Band $band): array => [$band->id(), $band->size(), $band->glory()->total(), round($band->silver(), 1)], $game->bands()),
        );
        $io->success(\sprintf('Сид %d: %d суток за %.2f с, победила дружина %d.', $seed, $balance->days, $seconds, $game->winner()->id()));

        return Command::SUCCESS;
    }
}
