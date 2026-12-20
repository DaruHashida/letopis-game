<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Movement;

use Poka\Engine\Band\CellSigns;
use Poka\Engine\Band\Knowledge;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

/**
 * Насколько опасна клетка на взгляд дружины, от 0 до 1. Снимок её знания: строится на один поиск пути.
 */
final class RiskMap
{
    /** @var array<int, CellSigns> */
    private readonly array $visits;

    /** @var array<int, Terrain> */
    private readonly array $terrain;

    /** @var array<int, true> */
    private readonly array $dangers;

    /** @var array<int, true> */
    private array $safe = [];

    /** @var array<int, float> */
    private array $risks = [];

    public function __construct(
        private readonly Balance $balance,
        Knowledge $knowledge,
    ) {
        $this->visits = $knowledge->visits();
        $this->terrain = $knowledge->terrains();
        $this->dangers = $knowledge->dangers();
        foreach ($this->visits as $key => $signs) {
            $this->safe[$key] = true;
            if (!$signs->dangerNear) {
                foreach (Cell::neighbourKeys8($key, $balance->mapSize) as $neighbour) {
                    $this->safe[$neighbour] = true;
                }
            }
        }
    }

    /** @param int $key ключ клетки */
    public function risk(int $key): float
    {
        return $this->risks[$key] ??= $this->assess($key);
    }

    private function assess(int $key): float
    {
        if (isset($this->safe[$key])) {
            return 0.0;
        }
        if (isset($this->dangers[$key])) {
            return 1.0;
        }
        $highest = null;
        foreach (Cell::neighbourKeys8($key, $this->balance->mapSize) as $witness) {
            if (isset($this->visits[$witness]) && $this->visits[$witness]->dangerNear) {
                $highest = max($highest ?? 0.0, $this->riskByOmen($witness));
            }
        }

        return $highest ?? $this->balance->blindRisk;
    }

    /** Приметы говорят об одном из непроверенных соседей — риск делится между ними. */
    private function riskByOmen(int $witness): float
    {
        $suspects = 0;
        $explained = false;
        foreach (Cell::neighbourKeys8($witness, $this->balance->mapSize) as $key) {
            if (isset($this->dangers[$key])) {
                $explained = true;
            } elseif (!isset($this->safe[$key]) && Terrain::Mountains !== ($this->terrain[$key] ?? null)) {
                ++$suspects;
            }
        }

        return 1.0 / max(1, $suspects) * ($explained ? $this->balance->explainedOmenShare : 1.0);
    }
}
