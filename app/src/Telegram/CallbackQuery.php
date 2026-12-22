<?php

declare(strict_types=1);

namespace App\Telegram;

/** Нажатие кнопки под сообщением бота. */
final readonly class CallbackQuery
{
    public function __construct(
        public string $id,
        public int $userId,
        public int $chatId,
        public int $messageId,
        public string $data,
        public string $senderName = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $update обновление Telegram
     *
     * @return self|null null — это не нажатие кнопки
     */
    public static function fromUpdate(array $update): ?self
    {
        $query = $update['callback_query'] ?? null;
        if (!\is_array($query)) {
            return null;
        }
        $from = \is_array($query['from'] ?? null) ? $query['from'] : [];
        $message = \is_array($query['message'] ?? null) ? $query['message'] : [];
        $chat = \is_array($message['chat'] ?? null) ? $message['chat'] : [];
        $id = $query['id'] ?? null;
        $userId = $from['id'] ?? null;
        $chatId = $chat['id'] ?? null;
        $messageId = $message['message_id'] ?? null;
        $data = $query['data'] ?? null;
        if (!\is_string($id) || !\is_int($userId) || !\is_int($chatId) || !\is_int($messageId) || !\is_string($data)) {
            return null;
        }
        $name = $from['first_name'] ?? '';

        return new self($id, $userId, $chatId, $messageId, $data, \is_string($name) ? $name : '');
    }
}
