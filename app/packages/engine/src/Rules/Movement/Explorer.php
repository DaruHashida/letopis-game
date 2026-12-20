<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Movement;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Knowledge;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\World\Terrain;

/**
 * Разведка в сторону света: куда идти по краю изведанного.
 */
final readonly class Explorer
{
    public function __construct(
        private Balance $balance,
        private Pathfinder $pathfinder,
    ) {
    }

    /** @return non-empty-list<Cell>|null последняя клетка пути — цель разведки */
    public function path(Band $band, Side $side): ?array
    {
        $riskMap = $band->isStealthy() ? new RiskMap($this->balance, $band->knowledge()) : null;
        $target = null;
        $best = \INF;
        foreach ($this->frontier($band->knowledge()) as $key) {
            $score = $this->score($key, $band, $side, $riskMap);
            if ($score < $best) {
                $best = $score;
                $target = $key;
            }
        }
        if (null === $target) {
            return null;
        }

        return $this->pathfinder->find(
            $band->knowledge(),
            $band->pos(),
            static fn (int $key): bool => $key === $target,
            riskWeight: null === $riskMap ? 0.0 : $this->balance->exploreRiskWeight,
        )['path'] ?? null;
    }

    /** @return list<int> ключи непосещённых клеток рядом с посещёнными, по x, потом по y */
    private function frontier(Knowledge $knowledge): array
    {
        $visits = $knowledge->visits();
        $terrain = $knowledge->terrains();
        $dangers = $knowledge->dangers();
        $frontier = [];
        foreach ($visits as $visited => $_) {
            foreach (Cell::neighbourKeys4($visited, $this->balance->mapSize) as $key) {
                if (!isset($visits[$key]) && !isset($dangers[$key]) && Terrain::Mountains !== ($terrain[$key] ?? null)) {
                    $frontier[$key] = true;
                }
            }
        }
        ksort($frontier);

        return array_keys($frontier);
    }

    /** Меньше — лучше: ближе, безопаснее, больше нового вокруг и в нужную сторону. */
    private function score(int $key, Band $band, Side $side, ?RiskMap $riskMap): float
    {
        $terrain = $band->knowledge()->terrains();
        $cell = Cell::fromKey($key);
        $from = $band->pos();
        $score = (float) ($this->balance->exploreStepCost * $cell->manh($from));
        if (null !== $riskMap) {
            $score += $riskMap->risk($key) * $this->balance->exploreRiskCost;
        }
        $unknown = 0;
        foreach (Cell::neighbourKeys8($key, $this->balance->mapSize) as $neighbour) {
            if (!isset($terrain[$neighbour])) {
                ++$unknown;
            }
        }
        $score -= $this->balance->exploreUnknownBonus * $unknown;
        if (Terrain::Road === ($terrain[$key] ?? null)) {
            $score -= $this->balance->exploreRoadBonus;
        }
        [$dx, $dy] = $side->vector();

        return $score - $this->balance->exploreSideBonus * (($cell->x - $from->x) * $dx + ($cell->y - $from->y) * $dy);
    }
}
