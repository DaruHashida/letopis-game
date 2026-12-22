<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Событие движка в журнале: из него пишется летопись и по нему видно, что было на каждом тике. */
#[ORM\Entity]
#[ORM\Table(name: 'game_event')]
#[ORM\Index(name: 'game_event_tick', columns: ['game_id', 'tick'])]
class GameEventRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    /** @param array<string, mixed> $data */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'game_id', nullable: false, onDelete: 'CASCADE')]
        private Season $season,
        #[ORM\Column]
        private int $tick,
        #[ORM\Column(length: 32)]
        private string $type,
        // Номер дружины в сезоне, о которой событие, если она одна.
        #[ORM\Column(type: 'smallint', nullable: true)]
        private ?int $bandNumber,
        #[ORM\Column(type: 'json', options: ['jsonb' => true])]
        private array $data,
    ) {
    }

    public function tick(): int
    {
        return $this->tick;
    }

    public function type(): string
    {
        return $this->type;
    }
}
