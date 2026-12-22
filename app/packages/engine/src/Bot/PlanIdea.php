<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\OrderStep;

/**
 * Замысел: шаг наказа без нрава (у «Отлежаться» шагов нет), главная выгода и главный риск. Князь складывает до трёх замыслов в наказ.
 * Слова карточки пишет приложение: в движке нет падежей названий.
 */
final readonly class PlanIdea
{
    /**
     * @param list<OrderStep> $steps
     * @param ?Cell           $place где беда или где сбили цену
     * @param ?int            $band  о чьих людях речь: рядом ходят, держат столицу
     * @param ?Cell           $heard деревня, чьи слова о столице повторит воевода
     */
    public function __construct(
        public IdeaKind $kind,
        public array $steps,
        public Gain $gain,
        public Risk $risk,
        public ?Cell $place = null,
        public ?int $band = null,
        public ?Cell $heard = null,
    ) {
    }
}
