<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Сезон: как идёт и докуда дошёл. Сам мир — в снимке GameState. */
#[ORM\Entity]
#[ORM\Table(name: 'game')]
#[ORM\Index(name: 'game_status', columns: ['status'])]
class Season
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, enumType: SeasonStatus::class)]
    private SeasonStatus $status = SeasonStatus::Recruiting;

    #[ORM\Column]
    private int $tick = 0;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    public function __construct(
        #[ORM\Column]
        private int $seed,
        #[ORM\Column]
        private int $secondsPerTick,
        #[ORM\Column(type: 'bigint', nullable: true)]
        private ?int $channelId = null,
    ) {
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('Сезон ещё не сохранён.');
    }

    public function seed(): int
    {
        return $this->seed;
    }

    public function channelId(): ?int
    {
        return $this->channelId;
    }

    public function status(): SeasonStatus
    {
        return $this->status;
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function start(\DateTimeImmutable $at): void
    {
        if (SeasonStatus::Recruiting !== $this->status) {
            throw new \LogicException("Сезон {$this->id()} уже начат.");
        }
        $this->status = SeasonStatus::Running;
        $this->startedAt = $at;
    }

    /** До какого тика сезон должен дойти к этому часу: тик идёт раз в secondsPerTick секунд от начала. */
    public function dueTick(\DateTimeImmutable $now): int
    {
        if (null === $this->startedAt) {
            return 0;
        }

        return max(0, intdiv($now->getTimestamp() - $this->startedAt->getTimestamp(), $this->secondsPerTick));
    }

    public function reach(int $tick, bool $over): void
    {
        $this->tick = $tick;
        if ($over) {
            $this->status = SeasonStatus::Finished;
        }
    }
}
