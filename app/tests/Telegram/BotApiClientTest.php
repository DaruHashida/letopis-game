<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\BotApiClient;
use App\Telegram\BotApiException;
use App\Telegram\Keyboard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class BotApiClientTest extends TestCase
{
    private const TOKEN = '123:secret-token';

    public function testSendMessage(): void
    {
        $response = new JsonMockResponse(['ok' => true, 'result' => ['message_id' => 9]]);

        self::assertSame(9, self::client($response)->sendMessage(42, 'Привет'));

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.telegram.org/bot123:secret-token/sendMessage', $response->getRequestUrl());
        self::assertSame(['chat_id' => 42, 'text' => 'Привет'], self::sentBody($response));
    }

    #[TestDox('Кнопки уходят как inline_keyboard: подпись и код')]
    public function testSendMessageWithKeyboard(): void
    {
        $response = new JsonMockResponse(['ok' => true, 'result' => ['message_id' => 9]]);

        self::client($response)->sendMessage(42, 'Замыслы', new Keyboard([[['Торг', 'i:1'], ['Засада', 'i:2']]]));

        self::assertSame(
            ['chat_id' => 42, 'text' => 'Замыслы', 'reply_markup' => ['inline_keyboard' => [[
                ['text' => 'Торг', 'callback_data' => 'i:1'],
                ['text' => 'Засада', 'callback_data' => 'i:2'],
            ]]]],
            self::sentBody($response),
        );
    }

    public function testEditMessageText(): void
    {
        $response = new JsonMockResponse(['ok' => true, 'result' => true]);

        self::client($response)->editMessageText(42, 9, 'Наказ готов');

        self::assertSame('https://api.telegram.org/bot123:secret-token/editMessageText', $response->getRequestUrl());
        self::assertSame(['chat_id' => 42, 'message_id' => 9, 'text' => 'Наказ готов'], self::sentBody($response));
    }

    #[TestDox('Дважды нажатая кнопка: текст тот же, отказ «not modified» — не ошибка')]
    public function testEditSameTextIsNotAnError(): void
    {
        $this->expectNotToPerformAssertions();
        $response = new JsonMockResponse(['ok' => false, 'description' => 'Bad Request: message is not modified'], ['http_code' => 400]);

        self::client($response)->editMessageText(42, 9, 'Наказ готов');
    }

    public function testAnswerCallbackQuery(): void
    {
        $response = new JsonMockResponse(['ok' => true, 'result' => true]);

        self::client($response)->answerCallbackQuery('cb7', 'Принято');

        self::assertSame(['callback_query_id' => 'cb7', 'text' => 'Принято'], self::sentBody($response));
    }

    #[TestDox('При 429 исключение помнит, сколько секунд велел ждать Telegram')]
    public function testRetryAfterIsKept(): void
    {
        $response = new JsonMockResponse(['ok' => false, 'description' => 'Too Many Requests', 'parameters' => ['retry_after' => 4]], ['http_code' => 429]);

        try {
            self::client($response)->sendMessage(1, 'Привет');
            self::fail('Ждали отказа.');
        } catch (BotApiException $failure) {
            self::assertTrue($failure->isTooManyRequests());
            self::assertSame(4, $failure->retryAfter);
        }
    }

    public function testGetUpdates(): void
    {
        $response = new JsonMockResponse(['ok' => true, 'result' => [['update_id' => 7]]]);

        self::assertSame([['update_id' => 7]], self::client($response)->getUpdates(5, 25));
        self::assertSame(['offset' => 5, 'timeout' => 25, 'allowed_updates' => ['message', 'callback_query']], self::sentBody($response));
        self::assertGreaterThan(25, $response->getRequestOptions()['timeout'], 'ждём дольше, чем сам Telegram');
    }

    public function testSetWebhook(): void
    {
        $response = new JsonMockResponse(['ok' => true, 'result' => true]);

        self::client($response)->setWebhook('https://poka.test/telegram/webhook', 'секрет');

        self::assertSame(
            ['url' => 'https://poka.test/telegram/webhook', 'secret_token' => 'секрет', 'allowed_updates' => ['message', 'callback_query']],
            self::sentBody($response),
        );
    }

    /** @return iterable<string, array{MockResponse, bool}> */
    public static function failures(): iterable
    {
        yield 'бота заблокировали' => [new JsonMockResponse(['ok' => false, 'description' => 'Forbidden'], ['http_code' => 403]), false];
        yield 'слишком часто' => [new JsonMockResponse(['ok' => false], ['http_code' => 429]), true];
        yield 'Telegram лежит' => [new MockResponse('<html>', ['http_code' => 502]), true];
        yield 'нет сети' => [new MockResponse(info: ['error' => 'Could not resolve https://api.telegram.org/bot'.self::TOKEN]), true];
    }

    #[DataProvider('failures')]
    #[TestDox('Ошибка не выдаёт токен: $_dataName')]
    public function testFailureHidesToken(MockResponse $response, bool $temporary): void
    {
        try {
            self::client($response)->sendMessage(1, 'Привет');
            self::fail('Ждали отказа.');
        } catch (BotApiException $failure) {
            self::assertSame($temporary, $failure->isTemporary());
            self::assertNull($failure->getPrevious());
            self::assertStringNotContainsString('secret-token', (string) $failure);
        }
    }

    public function testTokenIsRequired(): void
    {
        $this->expectException(\LogicException::class);
        (new BotApiClient(new MockHttpClient(), ''))->sendMessage(1, 'Привет');
    }

    private static function client(MockResponse $response): BotApiClient
    {
        return new BotApiClient(new MockHttpClient($response), self::TOKEN);
    }

    private static function sentBody(MockResponse $response): mixed
    {
        $body = $response->getRequestOptions()['body'];
        self::assertIsString($body);

        return json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
    }
}
