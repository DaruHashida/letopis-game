<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Geometry\Cell;

/**
 * Старые дороги к столице. Местами они заросли: местность там прежняя, но трасса идёт.
 */
final readonly class RoadNetwork
{
    /** @var array<int, Cell> ключ клетки → следующая клетка к столице */
    private array $next;

    /** @param list<Route> $routes */
    public function __construct(
        private array $routes,
        Cell $capital,
    ) {
        $next = [];
        foreach ($routes as $route) {
            $previous = $route->from;
            foreach ([...$route->cells, $capital] as $cell) {
                // Слились две трассы — дальше ведёт та, что проложена позже.
                $next[$previous->key()] = $cell;
                $previous = $cell;
            }
        }
        $this->next = $next;
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }

    /** Следующая клетка трассы к столице; null — клетка не на трассе. Деревня-начало — на трассе. */
    public function next(Cell $cell): ?Cell
    {
        return $this->next[$cell->key()] ?? null;
    }

    public function isOnRoute(Cell $cell): bool
    {
        return isset($this->next[$cell->key()]);
    }
}
