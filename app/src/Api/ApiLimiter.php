<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Лимиты API (ТЗ 8.3): чтение — по адресу клиента, изменение — по токену. Лишний запрос — 429 с Retry-After.
 * Лимитеры — через замыкания: хранилище в Redis не создаётся ради запросов мимо API.
 */
#[AsEventListener(KernelEvents::REQUEST, priority: 8)]
final readonly class ApiLimiter
{
    /**
     * @param \Closure(): RateLimiterFactoryInterface $read
     * @param \Closure(): RateLimiterFactoryInterface $write
     */
    public function __construct(
        #[AutowireServiceClosure('limiter.api_read')] private \Closure $read,
        #[AutowireServiceClosure('limiter.api_write')] private \Closure $write,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/api/v1/')) {
            return;
        }
        $limit = $request->isMethodSafe()
            ? ($this->read)()->create((string) $request->getClientIp())->consume()
            // Токен в ключ не кладём как есть: ключ лимита лежит в Redis.
            : ($this->write)()->create(hash('sha256', AdminToken::bearer($request) ?? (string) $request->getClientIp()))->consume();
        if (!$limit->isAccepted()) {
            throw ApiProblem::tooMany(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }
}
