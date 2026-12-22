<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Geometry\Cell;

/** Чужие, которых дружина видела: где, сколько их и сильнее ли нас. Из донесений — событий «встреча». */
final readonly class Sighting
{
    public function __construct(
        public int $tick,
        public int $bandId,
        public Cell $cell,
        public int $people,
        public bool $stronger,
    ) {
    }
}
