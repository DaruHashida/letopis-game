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
}
