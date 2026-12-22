<?php

declare(strict_types=1);

namespace App\Api;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Любая ошибка под /api/v1 уходит клиенту в формате RFC 9457, а не страницей Symfony.
 */
#[AsEventListener(KernelEvents::EXCEPTION)]
#[WithMonologChannel('api')]
final readonly class ProblemListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/v1/')) {
            return;
        }
        $error = $event->getThrowable();
        $body = match (true) {
            $error instanceof ApiProblem => $error->body(),
            $error instanceof HttpExceptionInterface => ['type' => 'about:blank', 'title' => $error->getMessage(), 'status' => $error->getStatusCode()],
            default => ['type' => 'about:blank', 'title' => 'Внутренняя ошибка', 'status' => 500],
        };
        if (500 === $body['status']) {
            $this->logger->error('Ошибка API: {error}', ['error' => $error->getMessage(), 'exception' => $error]);
        }
        $response = new JsonResponse($body, (int) $body['status'], ['Content-Type' => 'application/problem+json']);
        if ($error instanceof ApiProblem && null !== $error->retryAfter) {
            $response->headers->set('Retry-After', (string) $error->retryAfter);
        }
        if (401 === $body['status']) {
            $response->headers->set('WWW-Authenticate', 'Bearer');
        }
        if ($error instanceof HttpExceptionInterface) {
            $response->headers->add($error->getHeaders());
        }
        $event->setResponse($response);
    }
}
