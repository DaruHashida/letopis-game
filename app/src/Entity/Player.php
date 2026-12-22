<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Игрок Telegram. */
#[ORM\Entity]
#[ORM\Table(name: 'player')]
class Player
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'bigint', unique: true)]
        private int $tgUserId,
        #[ORM\Column(type: 'bigint')]
        private int $tgChatId,
        #[ORM\Column(length: 64)]
        private string $name,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function chatId(): int
    {
        return $this->tgChatId;
    }
}
