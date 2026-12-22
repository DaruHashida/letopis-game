<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Сообщение в очереди отправки в Telegram. */
#[ORM\Entity]
#[ORM\Table(name: 'outbox_message')]
#[ORM\Index(name: 'outbox_due', columns: ['status', 'send_after'])]
class OutboxMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private string $status = 'new';

    #[ORM\Column(type: 'smallint')]
    private int $attempts = 0;

    /** @param array<mixed>|null $keyboard */
    public function __construct(
        #[ORM\Column(type: 'bigint')]
        private int $chatId,
        #[ORM\Column(type: 'text')]
        private string $text,
        #[ORM\Column(type: 'json', nullable: true, options: ['jsonb' => true])]
        private ?array $keyboard,
        #[ORM\Column(type: 'datetimetz_immutable')]
        private \DateTimeImmutable $sendAfter,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function isNew(): bool
    {
        return 'new' === $this->status;
    }

    public function chatId(): int
    {
        return $this->chatId;
    }

    public function text(): string
    {
        return $this->text;
    }

    /** @return array<mixed>|null */
    public function keyboard(): ?array
    {
        return $this->keyboard;
    }

    public function attempt(): void
    {
        ++$this->attempts;
    }

    public function sent(): void
    {
        $this->status = 'sent';
    }

    /** Telegram отказал насовсем: бота заблокировали, чата нет. */
    public function failed(): void
    {
        $this->status = 'failed';
    }
}
