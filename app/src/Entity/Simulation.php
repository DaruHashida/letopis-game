<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Прогон сезонов, заказанный через API: заявка ждёт в очереди, воркер прогоняет и пишет итоги. */
#[ORM\Entity]
#[ORM\Table(name: 'simulation')]
#[ORM\Index(name: 'simulation_status', columns: ['status'])]
class Simulation
{
    #[ORM\Column(length: 16, enumType: SimulationStatus::class)]
    private SimulationStatus $status = SimulationStatus::Queued;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true, options: ['jsonb' => true])]
    private ?array $result = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /**
     * @param array{seasons: int, seed: int, roster: list<string>|null, overrides: array<string, int|float>} $params
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'guid')]
        private string $id,
        #[ORM\Column(type: 'json', options: ['jsonb' => true])]
        private array $params,
        #[ORM\Column(type: 'datetimetz_immutable')]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function status(): SimulationStatus
    {
        return $this->status;
    }

    /** @return array{seasons: int, seed: int, roster: list<string>|null, overrides: array<string, int|float>} */
    public function params(): array
    {
        return $this->params;
    }

    /** @return array<string, mixed>|null */
    public function result(): ?array
    {
        return $this->result;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function finishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function run(): void
    {
        $this->status = SimulationStatus::Running;
    }

    /** @param array<string, mixed> $result */
    public function finish(array $result, \DateTimeImmutable $at): void
    {
        $this->status = SimulationStatus::Done;
        $this->result = $result;
        $this->finishedAt = $at;
    }

    public function fail(string $error, \DateTimeImmutable $at): void
    {
        $this->status = SimulationStatus::Failed;
        $this->result = ['error' => $error];
        $this->finishedAt = $at;
    }
}
