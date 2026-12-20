<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebhookTest extends WebTestCase
{
    #[TestDox('/start через вебхук: бот отвечает в тот же чат')]
    public function testStart(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('/start', 'Ольга'));

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $api->sent());
        [$chatId, $text] = $api->sent()[0];
        self::assertSame(42, $chatId);
        self::assertStringStartsWith('Здравствуй, князь Ольга!', $text);
        self::assertStringContainsString('Пока ты спал', $text);
    }

    public function testUnknownTextGetsHint(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('что тут делать?'));

        self::assertStringContainsString('/start', $api->sent()[0][1] ?? '');
        self::assertCount(1, $api->sent());
    }

    public function testBotKeepsSilentInGroups(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('разговор не с ботом', chatType: 'group'));

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $api->sent());
    }

    #[TestDox('Без верного секрета вебхук закрыт')]
    public function testWrongSecret(): void
    {
        [$client, $api] = self::bot();

        self::post($client, self::update('/start'), 'чужой');
        self::assertResponseStatusCodeSame(403);
        self::post($client, self::update('/start'), null);
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $api->sent());
    }

    public function testBrokenJson(): void
    {
        [$client] = self::bot();

        self::post($client, '{"message":');

        self::assertResponseStatusCodeSame(400);
    }

    public function testOtherUpdatesAreIgnored(): void
    {
        [$client, $api] = self::bot();

        self::post($client, '{"update_id": 1, "edited_message": {"text": "/start"}}');
        self::assertResponseStatusCodeSame(204);
        self::post($client, '{"update_id": 2, "message": {"chat": {"id": 42}, "photo": []}}');
        self::assertResponseStatusCodeSame(204);

        self::assertSame([], $api->sent());
    }

    #[TestDox('Telegram не принял ответ — вебхук всё равно 204, иначе обновление придёт снова')]
    public function testTelegramFailure(): void
    {
        [$client] = self::bot(new RecordingBotApi(failure: BotApiException::refused('sendMessage', 403, 'bot was blocked')));

        self::post($client, self::update('/start'));

        self::assertResponseStatusCodeSame(204);
    }

    /** @return array{KernelBrowser, RecordingBotApi} */
    private static function bot(RecordingBotApi $api = new RecordingBotApi()): array
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(BotApi::class, $api);

        return [$client, $api];
    }

    private static function update(string $text, string $name = '', string $chatType = 'private'): string
    {
        return json_encode([
            'update_id' => 1,
            'message' => ['chat' => ['id' => 42, 'type' => $chatType], 'from' => ['first_name' => $name], 'text' => $text],
        ], \JSON_THROW_ON_ERROR);
    }

    private static function post(KernelBrowser $client, string $body, ?string $secret = 'test-secret'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $secret) {
            $server['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] = $secret;
        }
        $client->request('POST', '/telegram/webhook', server: $server, content: $body);
    }
}
