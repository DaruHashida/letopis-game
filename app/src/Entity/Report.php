<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Готовое донесение дружине или выпуск канала. */
#[ORM\Entity]
#[ORM\Table(name: 'report')]
#[ORM\Index(name: 'report_tick', columns: ['game_id', 'tick'])]
class Report
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'game_id', nullable: false, onDelete: 'CASCADE')]
        private Season $season,
        // Пусто — выпуск канала.
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        private ?Band $band,
        #[ORM\Column]
        private int $tick,
        // утро, полдень, вечер, выпуск
        #[ORM\Column(length: 16)]
        private string $kind,
        #[ORM\Column(type: 'text')]
        private string $text,
    ) {
    }

    public function text(): string
    {
        return $this->text;
    }
}
