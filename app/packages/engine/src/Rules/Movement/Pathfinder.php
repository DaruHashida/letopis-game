<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Movement;

use Poka\Engine\Band\Knowledge;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;

/**
 * Дейкстра по карте, какой её знает дружина.
 */
final readonly class Pathfinder
{
    public function __construct(private Balance $balance)
    {
    }

    /**
     * @param callable(int): bool $isGoal         годится ли клетка с этим ключом; стартовая целью не бывает
     * @param bool                $throughUnknown идти ли через неизвестное; сама цель неизвестной быть может всегда
     * @param float               $riskWeight     насколько обходить клетки, где может быть беда
     *
     * @return array{path: non-empty-list<Cell>, cost: float}|null путь без стартовой клетки; null — дойти нельзя
     */
    public function find(Knowledge $knowledge, Cell $from, callable $isGoal, bool $throughUnknown = false, float $riskWeight = 0.0): ?array
    {
        $size = $this->balance->mapSize;
        $terrain = $knowledge->terrains();
        $dangers = $knowledge->dangers();
        $riskMap = $riskWeight > 0 ? new RiskMap($this->balance, $knowledge) : null;
        $start = $from->key();
        $costs = [$start => 0.0];
        $cameFrom = [];
        // Из равных по цене первой выходит клетка с меньшим x, потом с меньшим y: таков порядок ключей.
        /** @var \SplMinHeap<array{float, int}> $queue */
        $queue = new \SplMinHeap();
        $queue->insert([0.0, $start]);

        while (!$queue->isEmpty()) {
            [$cost, $key] = $queue->extract();
            if ($cost > $costs[$key]) {
                continue;
            }
            if ($key !== $start && $isGoal($key)) {
                return ['path' => self::unwind($key, $start, $cameFrom), 'cost' => $cost];
            }
            foreach (Cell::neighbourKeys4($key, $size) as $next) {
                $kind = $terrain[$next] ?? null;
                if (isset($dangers[$next]) || (null !== $kind && !$kind->passable())) {
                    continue;
                }
                if (null === $kind && !$throughUnknown && !$isGoal($next)) {
                    continue;
                }
                $step = (float) (null === $kind ? $this->balance->unknownCellCost : $kind->baseMoveTime());
                if (null !== $riskMap) {
                    $step += $riskWeight * $riskMap->risk($next) * $this->balance->riskCost;
                }
                $total = $cost + $step;
                if ($total < ($costs[$next] ?? \INF)) {
                    $costs[$next] = $total;
                    $cameFrom[$next] = $key;
                    $queue->insert([$total, $next]);
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, int> $cameFrom
     *
     * @return non-empty-list<Cell>
     */
    private static function unwind(int $goal, int $start, array $cameFrom): array
    {
        $path = [Cell::fromKey($goal)];
        for ($key = $cameFrom[$goal]; $key !== $start; $key = $cameFrom[$key]) {
            $path[] = Cell::fromKey($key);
        }

        return array_reverse($path);
    }
}
