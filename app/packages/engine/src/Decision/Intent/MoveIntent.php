<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Intent;

use Poka\Engine\Band\Activity;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;

/** Выйти в путь. Идут только в первую клетку: дальше путь считают заново при следующем решении. */
final readonly class MoveIntent implements Intent
{
    /**
     * @param non-empty-list<Cell> $path
     * @param bool                 $flight уходят от чужих: в ответ на нападение это попытка уйти
     * @param ?Side                $side   куда разведывают
     */
    public function __construct(
        public array $path,
        public Activity $activity,
        public bool $flight = false,
        public ?Side $side = null,
    ) {
    }

    public function next(): Cell
    {
        return $this->path[0];
    }

    public function goal(): Cell
    {
        return $this->path[\count($this->path) - 1];
    }
}
