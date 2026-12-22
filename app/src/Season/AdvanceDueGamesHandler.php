<?php

declare(strict_types=1);

namespace App\Season;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class AdvanceDueGamesHandler
{
    public function __construct(
        private GameService $games,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdvanceDueGames $message): void
    {
        foreach ($this->games->due($this->clock->now()) as $seasonId) {
            $this->bus->dispatch(new AdvanceGame($seasonId));
        }
    }
}
