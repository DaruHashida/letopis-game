<?php

declare(strict_types=1);

namespace App\Command;

use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use App\Telegram\WebhookController;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand('bot:webhook', 'Сообщает Telegram, куда слать сообщения боту')]
final class BotWebhookCommand extends Command
{
    public function __construct(
        private readonly BotApi $botApi,
        #[Autowire(env: 'PUBLIC_URL')]
        private readonly string $publicUrl,
        #[\SensitiveParameter]
        #[Autowire(env: 'TELEGRAM_WEBHOOK_SECRET')]
        private readonly string $secret,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!str_starts_with($this->publicUrl, 'https://')) {
            $io->error('PUBLIC_URL должен начинаться с https:// — иначе Telegram вебхук не примет.');

            return Command::FAILURE;
        }
        if (1 !== preg_match('/^[\w-]{16,256}$/', $this->secret)) {
            $io->error('TELEGRAM_WEBHOOK_SECRET: от 16 до 256 знаков из A-Z, a-z, 0-9, _ и -.');

            return Command::FAILURE;
        }

        $url = rtrim($this->publicUrl, '/').WebhookController::PATH;
        try {
            $this->botApi->setWebhook($url, $this->secret);
        } catch (BotApiException $failure) {
            $io->error($failure->getMessage());

            return Command::FAILURE;
        }
        $io->success('Вебхук установлен: '.$url);

        return Command::SUCCESS;
    }
}
