<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Knowledge;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\CellSigns;
use Poka\Engine\Band\PriceSeen;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * Что дружина узнаёт, войдя в клетку или стоя на старте.
 */
final readonly class Reveal
{
    public function __construct(
        private Balance $balance,
        private World $world,
        private Market $market,
    ) {
    }

    /** @param iterable<Band> $bands все дружины сезона: дым чужого лагеря виден издалека */
    public function around(Band $band, iterable $bands, int $tick): CellSigns
    {
        $here = $band->pos();
        $knowledge = $band->knowledge();
        $neighbours = $here->neighbours8($this->world->size());

        $dangerNear = false;
        $stones = Terrain::Road === $this->world->terrain($here);
        $knowledge->learnTerrain($here, $this->world->terrain($here), $tick);
        foreach ($neighbours as $cell) {
            $terrain = $this->world->terrain($cell);
            $knowledge->learnTerrain($cell, $terrain, $tick);
            $dangerNear = $dangerNear || null !== $this->world->dangerAt($cell);
            $stones = $stones || Terrain::Road === $terrain;
        }
        $signs = new CellSigns($dangerNear, $stones, $this->smokeNear($band, $bands));
        $knowledge->visit($here, $signs);

        $capital = $this->world->capital()->cell();
        if ($here->cheb($capital) <= $this->balance->capitalSight) {
            $knowledge->learnCapital($capital, $tick);
        }
        $village = $this->world->villageAt($here);
        if (null !== $village) {
            $knowledge->rememberPrice($here, new PriceSeen($tick, $this->market->price($village)));
        }

        return $signs;
    }

    /** @param iterable<Band> $bands */
    private function smokeNear(Band $band, iterable $bands): bool
    {
        foreach ($bands as $other) {
            if ($other !== $band && !$other->isEmpty() && !$other->isHidden() && !$other->isStealthy()
                && $other->pos()->cheb($band->pos()) <= 1) {
                return true;
            }
        }

        return false;
    }
}
