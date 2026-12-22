<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Черновик наказа: на каком шаге диалога игрок остановился (ТЗ 6.4) и что успел выбрать.
 * Номер правки растёт с каждым нажатием: кнопка из старого сообщения несёт старый номер — черновик для неё закрыт.
 *
 * @phpstan-type Idea array{title: string, steps: list<array<string, mixed>>}
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_draft')]
class OrderDraft
{
    #[ORM\Column]
    private int $revision = 0;

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $steps = [];

    #[ORM\Column(length: 16)]
    private string $nrav;

    /** @var list<Idea> */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $ideas = [];

    #[ORM\Column(type: 'text')]
    private string $cards = '';

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true, options: ['jsonb' => true])]
    private ?array $wip = null;

    #[ORM\Column(nullable: true)]
    private ?int $editingStep = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** @param list<array<string, mixed>> $steps наказ, с которого начинается черновик: вчерашний */
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private Band $band,
        // К каким 21:00 наказ: номер суток сезона.
        #[ORM\Column(type: 'smallint')]
        private int $day,
        array $steps,
        string $nrav,
        #[ORM\Column(length: 16)]
        private string $stage,
        \DateTimeImmutable $now,
    ) {
        $this->steps = $steps;
        $this->nrav = $nrav;
        $this->updatedAt = $now;
    }

    /**
     * Новые сутки: черновик снова начинается с вчерашнего наказа, старые кнопки больше не действуют.
     *
     * @param list<array<string, mixed>> $steps
     * @param list<Idea>                 $ideas
     */
    public function restart(int $day, array $steps, string $nrav, string $stage, array $ideas, string $cards, \DateTimeImmutable $now): void
    {
        $this->day = $day;
        $this->steps = $steps;
        $this->nrav = $nrav;
        $this->stage = $stage;
        $this->ideas = $ideas;
        $this->cards = $cards;
        $this->wip = null;
        $this->editingStep = null;
        $this->touch($now);
    }

    public function band(): Band
    {
        return $this->band;
    }

    public function day(): int
    {
        return $this->day;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function stage(): string
    {
        return $this->stage;
    }

    public function moveTo(string $stage): void
    {
        $this->stage = $stage;
    }

    /** @return list<array<string, mixed>> */
    public function steps(): array
    {
        return $this->steps;
    }

    /** @param list<array<string, mixed>> $steps */
    public function setSteps(array $steps): void
    {
        $this->steps = $steps;
    }

    public function nrav(): string
    {
        return $this->nrav;
    }

    public function setNrav(string $nrav): void
    {
        $this->nrav = $nrav;
    }

    /** @return list<Idea> */
    public function ideas(): array
    {
        return $this->ideas;
    }

    /** Карточки замыслов словами — как их написал воевода вечером. */
    public function cards(): string
    {
        return $this->cards;
    }

    /** @return array<string, mixed> шаг, который игрок сейчас собирает */
    public function wip(): array
    {
        return $this->wip ?? [];
    }

    /** @param array<string, mixed>|null $wip */
    public function setWip(?array $wip): void
    {
        $this->wip = $wip;
    }

    /** @return int|null какой шаг правят; null — добавляют новый */
    public function editingStep(): ?int
    {
        return $this->editingStep;
    }

    public function setEditingStep(?int $step): void
    {
        $this->editingStep = $step;
    }

    /** Нажатие принято: старые кнопки больше не действуют. */
    public function touch(\DateTimeImmutable $now): void
    {
        ++$this->revision;
        $this->updatedAt = $now;
    }
}
