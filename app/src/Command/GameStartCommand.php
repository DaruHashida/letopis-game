<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Season;
use App\Entity\SeasonStatus;
use App\Season\GameService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('game:start', 'Запускает сезон из набора: места людей по жребию, пустые занимают боты')]
final class GameStartCommand extends Command
{
    public function __construct(
        private readonly GameService $games,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Номер сезона из game:new');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $id = filter_var($input->getArgument('id'), \FILTER_VALIDATE_INT);
        $season = false === $id ? null : $this->em->find(Season::class, $id);
        if (null === $season || SeasonStatus::Recruiting !== $season->status()) {
            $io->error('Такого сезона в наборе нет.');

            return Command::INVALID;
        }

        $this->games->start($season->id(), $this->clock->now());
        $io->success(\sprintf('Сезон %d начался.', $season->id()));

        return Command::SUCCESS;
    }
}
