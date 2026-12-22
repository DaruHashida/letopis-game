<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Дружина в сезоне: чья она — игрока или бота этого стиля. */
#[ORM\Entity]
#[ORM\Table(name: 'band')]
#[ORM\UniqueConstraint(name: 'band_number', columns: ['game_id', 'number'])]
class Band
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?int $outAtTick = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'game_id', nullable: false, onDelete: 'CASCADE')]
        private Season $season,
        // Номер дружины в движке: им дружину называют события.
        #[ORM\Column(type: 'smallint')]
        private int $number,
        #[ORM\Column(length: 64)]
        private string $princeName,
        #[ORM\Column(length: 32, nullable: true)]
        private ?string $botStyle = null,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true)]
        private ?Player $player = null,
    ) {
    }

    public function number(): int
    {
        return $this->number;
    }

    public function botStyle(): ?string
    {
        return $this->botStyle;
    }
}
