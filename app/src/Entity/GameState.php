<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Снимок мира и дружин. Версия растёт с каждой записью: если снимок успел записать кто-то другой,
 * Doctrine откажет (оптимистичная блокировка), и тик не пройдёт дважды.
 */
#[ORM\Entity]
#[ORM\Table(name: 'game_state')]
class GameState
{
    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(name: 'game_id', onDelete: 'CASCADE')]
        private Season $season,
        #[ORM\Column]
        private int $tick,
        // Текст, а не jsonb: jsonb переставляет ключи, а порядок ключей в снимке — часть состояния.
        #[ORM\Column(type: 'text')]
        private string $state,
    ) {
    }

    public function state(): string
    {
        return $this->state;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function replace(int $tick, string $state): void
    {
        $this->tick = $tick;
        $this->state = $state;
    }
}
