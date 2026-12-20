<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class WebhookController
{
    public const PATH = '/telegram/webhook';

    public function __construct(
        private UpdateRouter $router,
        #[\SensitiveParameter]
        #[Autowire(env: 'TELEGRAM_WEBHOOK_SECRET')]
        private string $secret,
    ) {
    }

    #[Route(self::PATH, name: 'telegram_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $given = $request->headers->get('X-Telegram-Bot-Api-Secret-Token', '');
        // Без заданного секрета вебхук закрыт для всех.
        if ('' === $this->secret || !hash_equals($this->secret, (string) $given)) {
            return new Response(status: Response::HTTP_FORBIDDEN);
        }

        try {
            $update = $request->toArray();
        } catch (JsonException) {
            return new Response(status: Response::HTTP_BAD_REQUEST);
        }
        $this->router->route($update);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
