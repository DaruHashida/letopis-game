<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Наказ на сутки: какой отдали и откуда он взялся. */
#[ORM\Entity]
#[ORM\Table(name: 'band_order')]
#[ORM\Index(name: 'band_order_day', columns: ['band_id', 'day'])]
class BandOrder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param list<array<string, mixed>> $steps */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Band $band,
        #[ORM\Column(type: 'smallint')]
        private int $day,
        #[ORM\Column(type: 'json', options: ['jsonb' => true])]
        private array $steps,
        #[ORM\Column(length: 16)]
        private string $nrav,
        // замысел, свой, как вчера, бот
        #[ORM\Column(length: 16)]
        private string $source,
        #[ORM\Column(type: 'datetimetz_immutable')]
        private \DateTimeImmutable $submittedAt,
    ) {
    }

    public function band(): Band
    {
        return $this->band;
    }

    public function day(): int
    {
        return $this->day;
    }

    /** @return list<array<string, mixed>> */
    public function steps(): array
    {
        return $this->steps;
    }

    public function nrav(): string
    {
        return $this->nrav;
    }

    public function source(): string
    {
        return $this->source;
    }
}
