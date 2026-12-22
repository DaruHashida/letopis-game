<?php

declare(strict_types=1);

namespace App\Command;

use App\Season\GameService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('game:new', 'Открывает набор в сезон: люди записываются через /join, запускает game:start')]
final class GameNewCommand extends Command
{
    /** Тик — десять игровых минут; на живой скорости столько же идёт и на часах. */
    private const LIVE_SECONDS_PER_TICK = 600;

    public function __construct(private readonly GameService $games)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Номер сезона: от него мир и места ботов', '46')
            ->addOption('seconds-per-tick', null, InputOption::VALUE_REQUIRED, 'Секунд на тик; 6 — сутки примерно за 15 минут', (string) self::LIVE_SECONDS_PER_TICK)
            ->addOption('channel', null, InputOption::VALUE_REQUIRED, 'Канал летописи: номер чата, у каналов он отрицательный');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $seed = filter_var($input->getOption('seed'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $seconds = filter_var($input->getOption('seconds-per-tick'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $channel = $input->getOption('channel');
        $channel = null === $channel ? null : filter_var($channel, \FILTER_VALIDATE_INT);
        if (false === $seed || false === $seconds || false === $channel) {
            $io->error('Номер сезона — целое не меньше 0, секунд на тик — не меньше 1, канал — номер чата.');

            return Command::INVALID;
        }

        $season = $this->games->open($seed, $seconds, $channel);
        $io->success(\sprintf('Набор в сезон %d открыт: тик раз в %d с. Запуск — game:start %1$d.', $season->id(), $seconds));

        return Command::SUCCESS;
    }
}
