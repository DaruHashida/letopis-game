<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Poka\Engine\Band\Activity;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Geometry\Side;

/** Дружина в конце тика: летопись по этим строкам рассказывает, что было между событиями. */
#[ORM\Entity]
#[ORM\Table(name: 'band_trace')]
#[ORM\UniqueConstraint(name: 'band_trace_tick', columns: ['game_id', 'tick', 'band_number'])]
class BandTraceRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    /** @param list<string> $names */
    private function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'game_id', nullable: false, onDelete: 'CASCADE')]
        private Season $season,
        #[ORM\Column]
        private int $tick,
        #[ORM\Column(type: 'smallint')]
        private int $bandNumber,
        #[ORM\Column(length: 32, enumType: Activity::class)]
        private Activity $activity,
        #[ORM\Column(type: 'smallint', nullable: true, enumType: Side::class)]
        private ?Side $scouting,
        #[ORM\Column(type: 'smallint')]
        private int $x,
        #[ORM\Column(type: 'smallint')]
        private int $y,
        // Люди по порядку: json, а не jsonb, — порядок сохраняется как есть.
        #[ORM\Column(type: 'json')]
        private array $names,
        #[ORM\Column]
        private bool $holds,
        #[ORM\Column]
        private bool $quiet,
        #[ORM\Column(length: 16, nullable: true, enumType: Motive::class)]
        private ?Motive $motive,
        #[ORM\Column(type: 'smallint', nullable: true)]
        private ?int $step,
    ) {
    }

    public static function of(Season $season, BandTrace $row): self
    {
        return new self($season, $row->tick, $row->bandId, $row->activity, $row->scouting, $row->cell->x, $row->cell->y, $row->names, $row->holds, $row->quiet, $row->motive, $row->step);
    }
}
