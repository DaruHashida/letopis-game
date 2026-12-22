<?php

declare(strict_types=1);

namespace App\Season;

use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Тик сезона в воркере. Блокировка в Redis — чтобы два воркера не взялись за один сезон;
 * если всё же взялись, второй упрётся в версию снимка.
 */
#[AsMessageHandler]
final readonly class AdvanceGameHandler
{
    private const LOCK_SECONDS = 120.0;

    public function __construct(
        private GameService $games,
        private LockFactory $locks,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AdvanceGame $message): void
    {
        $lock = $this->locks->createLock('season-'.$message->seasonId, self::LOCK_SECONDS);
        if (!$lock->acquire()) {
            return;
        }
        try {
            $this->games->advance($message->seasonId, $this->clock->now());
        } finally {
            $lock->release();
        }
    }
}
