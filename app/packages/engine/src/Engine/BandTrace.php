<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

use Poka\Engine\Band\Activity;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;

/**
 * Дружина в конце тика: летопись по этим строкам рассказывает, что было между событиями.
 */
final readonly class BandTrace
{
    /**
     * @param list<string> $names  люди по порядку
     * @param bool         $quiet  идёт скрытно: дыма её лагеря не видно
     * @param ?Motive      $motive null — в этот тик не решала: в пути или пуста
     * @param ?int         $step   номер шага наказа, по которому шла
     */
    public function __construct(
        public int $tick,
        public int $bandId,
        public Activity $activity,
        public ?Side $scouting,
        public Cell $cell,
        public array $names,
        public bool $holds,
        public bool $quiet,
        public ?Motive $motive,
        public ?int $step,
    ) {
    }
}
