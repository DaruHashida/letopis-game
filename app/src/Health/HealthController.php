<?php

declare(strict_types=1);

namespace App\Health;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class HealthController
{
    public function __construct(private HealthCheck $healthCheck)
    {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $services = $this->healthCheck->run();
        $healthy = !\in_array(false, $services, true);

        return new JsonResponse(
            ['status' => $healthy ? 'ok' : 'fail', 'services' => $services],
            $healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}
