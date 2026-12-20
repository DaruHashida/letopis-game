<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class BotApiClient implements BotApi
{
    private const URL = 'https://api.telegram.org/bot%s/%s';

    /** Запас к долгому опросу, чтобы наш таймаут не сработал раньше ответа Telegram. */
    private const TIMEOUT_MARGIN = 10;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[\SensitiveParameter]
        #[Autowire(env: 'TELEGRAM_BOT_TOKEN')]
        private string $token,
    ) {
    }

    public function sendMessage(int $chatId, string $text): void
    {
        $this->call('sendMessage', ['chat_id' => $chatId, 'text' => $text]);
    }

    public function getUpdates(int $offset, int $timeout): array
    {
        $updates = $this->call('getUpdates', [
            'offset' => $offset,
            'timeout' => $timeout,
            'allowed_updates' => ['message'],
        ], $timeout + self::TIMEOUT_MARGIN);

        return \is_array($updates) ? array_values(array_filter($updates, is_array(...))) : [];
    }

    public function setWebhook(string $url, string $secret): void
    {
        $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
        ]);
    }

    /** @param array<string, mixed> $parameters */
    private function call(string $method, array $parameters, int $timeout = self::TIMEOUT_MARGIN): mixed
    {
        if ('' === $this->token) {
            throw new \LogicException('Не задан TELEGRAM_BOT_TOKEN.');
        }

        try {
            $response = $this->httpClient->request('POST', \sprintf(self::URL, $this->token, $method), [
                'json' => $parameters,
                'timeout' => $timeout,
            ]);
            $code = $response->getStatusCode();
            $answer = $response->toArray(false);
        } catch (ExceptionInterface) {
            // Исходное исключение не прикладываем: в его тексте адрес с токеном.
            throw BotApiException::unreachable($method);
        }

        if (true !== ($answer['ok'] ?? false)) {
            $description = $answer['description'] ?? '';

            throw BotApiException::refused($method, $code, \is_string($description) ? $description : '');
        }

        return $answer['result'] ?? null;
    }
}
