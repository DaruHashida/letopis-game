<?php

declare(strict_types=1);

namespace App\Command;

use App\Season\GameService;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('game:new', 'Начинает сезон из ботов: дальше его ведёт воркер по часам')]
final class GameNewCommand extends Command
{
    /** Тик — десять игровых минут; на живой скорости столько же идёт и на часах. */
    private const LIVE_SECONDS_PER_TICK = 600;

    public function __construct(
        private readonly GameService $games,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Номер сезона: от него мир и места ботов', '46')
            ->addOption('seconds-per-tick', null, InputOption::VALUE_REQUIRED, 'Секунд на тик; 6 — сутки примерно за 15 минут', (string) self::LIVE_SECONDS_PER_TICK);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $seed = filter_var($input->getOption('seed'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $seconds = filter_var($input->getOption('seconds-per-tick'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $seed || false === $seconds) {
            $io->error('Номер сезона — целое не меньше 0, секунд на тик — не меньше 1.');

            return Command::INVALID;
        }

        $season = $this->games->create($seed, $seconds, $this->clock->now());
        $io->success(\sprintf('Сезон %d начался: тик раз в %d с.', $season->id(), $seconds));

        return Command::SUCCESS;
    }
}
