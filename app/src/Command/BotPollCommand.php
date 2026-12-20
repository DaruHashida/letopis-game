<?php

declare(strict_types=1);

namespace App\Command;

use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use App\Telegram\UpdateRouter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('bot:poll', 'Принимает сообщения боту долгим опросом — для разработки, вместо вебхука')]
final class BotPollCommand extends Command
{
    private const WAIT_SECONDS = 25;
    private const PAUSE_AFTER_FAILURE = 3;

    private bool $stopped = false;

    public function __construct(
        private readonly BotApi $botApi,
        private readonly UpdateRouter $router,
    ) {
        parent::__construct();
    }

    /** @return list<int> */
    public function getSubscribedSignals(): array
    {
        return \extension_loaded('pcntl') ? [\SIGINT, \SIGTERM] : [];
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->stopped = true;

        return false;
    }

    protected function configure(): void
    {
        $this->addOption('once', null, InputOption::VALUE_NONE, 'Забрать накопившееся и выйти');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $once = (bool) $input->getOption('once');
        $offset = 0;
        $io->writeln('Жду сообщений. Остановить — Ctrl+C.');

        do {
            try {
                $updates = $this->botApi->getUpdates($offset, $once ? 0 : self::WAIT_SECONDS);
            } catch (BotApiException $failure) {
                $io->error($failure->getMessage());
                if ($once || !$failure->isTemporary()) {
                    return Command::FAILURE;
                }
                sleep(self::PAUSE_AFTER_FAILURE);
                continue;
            }
            foreach ($updates as $update) {
                $this->router->route($update);
                if (\is_int($update['update_id'] ?? null)) {
                    $offset = max($offset, $update['update_id'] + 1);
                }
            }
            if ($once && [] !== $updates) {
                // Новый offset подтверждает разобранное, иначе следующий запуск получит его снова.
                $this->botApi->getUpdates($offset, 0);
            }
        } while (!$once && !$this->stopped);

        return Command::SUCCESS;
    }
}
