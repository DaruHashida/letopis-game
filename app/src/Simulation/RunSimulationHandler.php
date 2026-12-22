<?php

declare(strict_types=1);

namespace App\Simulation;

use App\Entity\Simulation;
use App\Entity\SimulationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RunSimulationHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private SimulationRunner $runner,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RunSimulation $message): void
    {
        $simulation = $this->em->find(Simulation::class, $message->id);
        if (null === $simulation || SimulationStatus::Queued !== $simulation->status()) {
            return;
        }
        $simulation->run();
        $this->em->flush();
        $params = $simulation->params();
        try {
            $simulation->finish($this->runner->run($params['seasons'], $params['seed'], $params['roster'], $params['overrides']), $this->clock->now());
        } catch (\Throwable $e) {
            $this->logger->error('Прогон {id} упал: {error}', ['id' => $simulation->id(), 'error' => $e->getMessage(), 'exception' => $e]);
            $simulation->fail($e->getMessage(), $this->clock->now());
        }
        $this->em->flush();
    }
}
