<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\IncomingMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IncomingMessageTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function texts(): iterable
    {
        yield 'простая' => ['/start', 'start'];
        yield 'с именем бота' => ['/start@poka_bot', 'start'];
        yield 'с хвостом' => ['/start from_link', 'start'];
        yield 'прописными' => ['/START', 'start'];
        yield 'по-русски' => ['/наказ тихо', 'наказ'];
        yield 'похожая, но другая' => ['/starting', 'starting'];
        yield 'не команда' => ['start', null];
        yield 'посреди текста' => ['жми /start', null];
        yield 'одна черта' => ['/', null];
    }

    #[DataProvider('texts')]
    public function testCommand(string $text, ?string $expected): void
    {
        self::assertSame($expected, (new IncomingMessage(1, $text))->command());
    }
}
