<?php

declare(strict_types=1);

namespace App\Telegram;

final readonly class IncomingMessage
{
    public function __construct(
        public int $chatId,
        public string $text,
        public bool $isPrivate = true,
        public string $senderName = '',
        public ?int $userId = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $update обновление Telegram
     *
     * @return self|null null — это не текстовое сообщение, отвечать не на что
     */
    public static function fromUpdate(array $update): ?self
    {
        $message = $update['message'] ?? null;
        if (!\is_array($message)) {
            return null;
        }
        $chat = $message['chat'] ?? null;
        $chatId = \is_array($chat) ? ($chat['id'] ?? null) : null;
        $text = $message['text'] ?? null;
        if (!\is_array($chat) || !\is_int($chatId) || !\is_string($text)) {
            return null;
        }
        $sender = $message['from'] ?? null;
        $name = \is_array($sender) ? ($sender['first_name'] ?? '') : '';
        $userId = \is_array($sender) ? ($sender['id'] ?? null) : null;

        return new self($chatId, $text, 'private' === ($chat['type'] ?? null), \is_string($name) ? $name : '', \is_int($userId) ? $userId : null);
    }

    /** Что написано после команды: «/join Всеволод» → «Всеволод». */
    public function argument(): string
    {
        return trim((string) preg_replace('~^/\w+(?:@\w+)?~u', '', $this->text));
    }

    /** Команда без косой черты и имени бота: «/start@poka_bot 1» → «start». */
    public function command(): ?string
    {
        return 1 === preg_match('~^/([\w]+)(?:@\w+)?(?:\s|$)~u', $this->text, $match) ? mb_strtolower($match[1]) : null;
    }
}
