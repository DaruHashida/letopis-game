<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Недописанный наказ: на каком шаге диалога игрок остановился. */
#[ORM\Entity]
#[ORM\Table(name: 'order_draft')]
class OrderDraft
{
    #[ORM\Column(nullable: true)]
    private ?int $editingStep = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $messageId = null;

    /** @param list<array<string, mixed>> $steps */
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private Band $band,
        #[ORM\Column(type: 'json', options: ['jsonb' => true])]
        private array $steps,
        #[ORM\Column(length: 32)]
        private string $stage,
        #[ORM\Column(type: 'datetimetz_immutable')]
        private \DateTimeImmutable $updatedAt,
    ) {
    }
}
