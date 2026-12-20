<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Knowledge;

use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Random\RandomSource;
use Poka\Engine\World\Capital;

/**
 * Кто кого видит в этом тике. Взаимно не всегда: засада и скрытный ход прячут одну сторону.
 */
final readonly class Visibility
{
    public function __construct(
        private Balance $balance,
        private Capital $capital,
        private RandomSource $random,
    ) {
    }

    /**
     * @param list<Band> $bands   по возрастанию id
     * @param list<int>  $arrived id тех, кто вошёл в клетку в этом тике
     *
     * @return array<int, list<int>> id дружины → id чужих, которых она видит
     */
    public function look(array $bands, array $arrived): array
    {
        $present = array_filter($bands, static fn (Band $band): bool => !$band->isEmpty() && !$band->isMoving());
        $seen = [];
        foreach ($present as $observer) {
            $seen[$observer->id()] = [];
            foreach ($present as $other) {
                if ($other !== $observer && $this->sees($observer, $other, \in_array($other->id(), $arrived, true))) {
                    $seen[$observer->id()][] = $other->id();
                }
            }
        }

        return $seen;
    }

    private function sees(Band $observer, Band $other, bool $justArrived): bool
    {
        if ($other->isHidden() || $observer->pos()->cheb($other->pos()) > 1) {
            return false;
        }
        $capital = $this->capital->cell();
        $wallBetween = !$observer->pos()->equals($other->pos())
            && ($observer->pos()->equals($capital) || $other->pos()->equals($capital));
        if ($wallBetween) {
            return false;
        }

        // Не chance(): прототип замечает и при броске ровно 0,5.
        return !$other->isStealthy() || !$justArrived || $this->random->float() <= $this->balance->stealthNotice;
    }
}
