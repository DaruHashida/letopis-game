<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Movement;

use Poka\Engine\Band\Band;
use Poka\Engine\Geometry\Cell;

/**
 * Куда уйти на шаг от чужих: правило «уйти» из 13.
 */
final readonly class FleeCell
{
    public function __construct(private int $mapSize)
    {
    }

    /**
     * Дальше всех от чужих; при равенстве — больше шагов до них, потом клетка, откуда пришли.
     *
     * @param non-empty-list<Cell> $threats где стоят чужие
     */
    public function choose(Band $band, array $threats): ?Cell
    {
        $knowledge = $band->knowledge();
        $options = [];
        foreach ($band->pos()->neighbours4($this->mapSize) as $cell) {
            if (true === $knowledge->terrain($cell)?->passable() && !$knowledge->isKnownDanger($cell)) {
                $options[] = $cell;
            }
        }
        $back = $band->prev();
        if (null !== $back && !$back->equals($band->pos()) && !\in_array($back, $options, false)) {
            $options[] = $back;
        }

        $best = null;
        $bestScore = null;
        foreach ($options as $cell) {
            $score = [
                min(array_map($cell->cheb(...), $threats)),
                array_sum(array_map($cell->manh(...), $threats)),
                null !== $back && $cell->equals($back) ? 1 : 0,
            ];
            if (null === $bestScore || $score > $bestScore) {
                $best = $cell;
                $bestScore = $score;
            }
        }

        return $best;
    }
}
