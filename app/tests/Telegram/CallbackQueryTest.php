<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\CallbackQuery;
use PHPUnit\Framework\TestCase;

final class CallbackQueryTest extends TestCase
{
    public function testFromUpdate(): void
    {
        $query = CallbackQuery::fromUpdate(['update_id' => 1, 'callback_query' => [
            'id' => 'cb7',
            'from' => ['id' => 42, 'first_name' => 'Ольга'],
            'message' => ['message_id' => 9, 'chat' => ['id' => 42]],
            'data' => '3:i:0',
        ]]);

        self::assertEquals(new CallbackQuery('cb7', 42, 42, 9, '3:i:0', 'Ольга'), $query);
    }

    public function testNotACallback(): void
    {
        self::assertNull(CallbackQuery::fromUpdate(['update_id' => 1, 'message' => ['text' => '/start']]));
        self::assertNull(CallbackQuery::fromUpdate(['update_id' => 1, 'callback_query' => ['id' => 'cb7']]));
    }
}
