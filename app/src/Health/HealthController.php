<?php

declare(strict_types=1);

namespace App\Health;

use OpenApi\Attributes as OA;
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
    #[Route('/api/v1/health', name: 'api_health', methods: ['GET'])]
    #[OA\Get(summary: 'Проверка базы, Redis и RabbitMQ', tags: ['Служебное'])]
    #[OA\Response(response: 200, description: 'Всё работает')]
    #[OA\Response(response: 503, description: 'Что-то из служб недоступно')]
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
