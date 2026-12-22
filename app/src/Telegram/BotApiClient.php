<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class BotApiClient implements BotApi
{
    private const URL = 'https://api.telegram.org/bot%s/%s';

    /** Сообщения и нажатия кнопок — больше боту ничего не нужно. */
    private const UPDATES = ['message', 'callback_query'];

    /** Запас к долгому опросу, чтобы наш таймаут не сработал раньше ответа Telegram. */
    private const TIMEOUT_MARGIN = 10;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[\SensitiveParameter]
        #[Autowire(env: 'TELEGRAM_BOT_TOKEN')]
        private string $token,
    ) {
    }

    public function sendMessage(int $chatId, string $text, ?Keyboard $keyboard = null): int
    {
        $sent = $this->call('sendMessage', ['chat_id' => $chatId, 'text' => $text, ...self::markup($keyboard)]);
        $id = \is_array($sent) ? ($sent['message_id'] ?? null) : null;

        return \is_int($id) ? $id : throw BotApiException::refused('sendMessage', 200, 'в ответе нет номера сообщения');
    }

    public function editMessageText(int $chatId, int $messageId, string $text, ?Keyboard $keyboard = null): void
    {
        try {
            $this->call('editMessageText', ['chat_id' => $chatId, 'message_id' => $messageId, 'text' => $text, ...self::markup($keyboard)]);
        } catch (BotApiException $e) {
            // Нажали ту же кнопку дважды — текст тот же, Telegram отказывает; менять нечего.
            if (!$e->isNotModified()) {
                throw $e;
            }
        }
    }

    public function answerCallbackQuery(string $callbackId, string $text = ''): void
    {
        $this->call('answerCallbackQuery', ['callback_query_id' => $callbackId, ...('' === $text ? [] : ['text' => $text])]);
    }

    public function getUpdates(int $offset, int $timeout): array
    {
        $updates = $this->call('getUpdates', [
            'offset' => $offset,
            'timeout' => $timeout,
            'allowed_updates' => self::UPDATES,
        ], $timeout + self::TIMEOUT_MARGIN);

        return \is_array($updates) ? array_values(array_filter($updates, is_array(...))) : [];
    }

    public function setWebhook(string $url, string $secret): void
    {
        $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => self::UPDATES,
        ]);
    }

    /** @return array{reply_markup?: array<string, mixed>} */
    private static function markup(?Keyboard $keyboard): array
    {
        return null === $keyboard ? [] : ['reply_markup' => $keyboard->toArray()];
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
            $parameters = $answer['parameters'] ?? null;
            $retryAfter = \is_array($parameters) ? ($parameters['retry_after'] ?? null) : null;

            throw BotApiException::refused($method, $code, \is_string($description) ? $description : '', \is_int($retryAfter) ? $retryAfter : 0);
        }

        return $answer['result'] ?? null;
    }
}
