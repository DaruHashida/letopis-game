<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/** До какого часа идёт шаг. */
enum Deadline: string
{
    case Morning = 'утро';
    case Noon = 'полдень';
    case Evening = 'вечер';
    case UntilDone = 'пока';

    /** Сколько тиков от вступления наказа в силу шаг ещё идёт; null — без срока. */
    public function ticks(): ?int
    {
        return match ($this) {
            self::Morning => 66,
            self::Noon => 90,
            self::Evening => 138,
            self::UntilDone => null,
        };
    }

    public function hasPassed(int $sinceOrder): bool
    {
        $ticks = $this->ticks();

        return null !== $ticks && $sinceOrder >= $ticks;
    }
}
