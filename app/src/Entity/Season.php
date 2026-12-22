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
    private const TICKS_PER_DAY = 144;
    /** Тик дня, когда бьёт 20:00: сутки начинаются в 21:00, тик — десять минут. */
    private const WINDOW_FROM = 138;
    private const WINDOW_SECONDS = 20;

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

    public function secondsPerTick(): int
    {
        return $this->secondsPerTick;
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

    /**
     * До какого тика сезон должен дойти к этому часу: тик идёт раз в secondsPerTick секунд от начала.
     * Окно наказа — тики с 20:00 до 21:00 — идёт не быстрее WINDOW_SECONDS на тик: на демо-скорости у игрока
     * остаются хотя бы две минуты на наказ (ФТ-09).
     */
    public function dueTick(\DateTimeImmutable $now): int
    {
        if (null === $this->startedAt) {
            return 0;
        }
        $elapsed = max(0, $now->getTimestamp() - $this->startedAt->getTimestamp());
        $window = max($this->secondsPerTick, self::WINDOW_SECONDS);
        $before = self::WINDOW_FROM * $this->secondsPerTick;
        $day = $before + (self::TICKS_PER_DAY - self::WINDOW_FROM) * $window;
        $into = $elapsed % $day;
        $tick = $into < $before ? intdiv($into, $this->secondsPerTick) : self::WINDOW_FROM + intdiv($into - $before, $window);

        return intdiv($elapsed, $day) * self::TICKS_PER_DAY + $tick;
    }

    public function reach(int $tick, bool $over): void
    {
        $this->tick = $tick;
        if ($over) {
            $this->status = SeasonStatus::Finished;
        }
    }
}
