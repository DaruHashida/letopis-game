<?php

declare(strict_types=1);

namespace Poka\Engine\World;

enum Terrain: string
{
    case Field = 'F';
    case Forest = 'W';
    case Swamp = 'S';
    case Mountains = 'M';
    case Road = 'R';
    case Village = 'V';
    case Capital = 'C';

    /** Сколько тиков идти в клетку этой местности. У гор — по перевалу старой дороги. */
    public function baseMoveTime(): int
    {
        return match ($this) {
            self::Road => 6,
            self::Field, self::Village, self::Capital, self::Mountains => 9,
            self::Forest => 15,
            self::Swamp => 30,
        };
    }

    /** Ходят ли сюда обычным путём. Через горы — только перевалом, шагом «дорога». */
    public function passable(): bool
    {
        return self::Mountains !== $this;
    }
}
