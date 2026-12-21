<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Capital;

use Poka\Engine\Band\Activity;
use Poka\Engine\Band\Band;
use Poka\Engine\Engine\Balance;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * Посты на старых дорогах у столицы: засады и заставы в четырёх шагах по кресту. Правило 20.
 */
final readonly class RoadPosts
{
    public function __construct(
        private Balance $balance,
        private World $world,
    ) {
    }

    /** Стоит постом на дороге у города. Кто уже вышел в путь, ещё стоит в своей клетке. */
    public function isPost(Band $band): bool
    {
        return !$band->isEmpty()
            && Terrain::Road === $this->world->terrain($band->pos())
            && $band->pos()->manh($this->world->capital()->cell()) <= $this->balance->roadReach
            && ($band->isHidden() || Activity::TollPost === $band->activity());
    }

    /**
     * Блокада: посты хотя бы на двух трассах, а если трасс меньше — на всех. Развилка считается за обе.
     *
     * @param list<Band> $posts
     */
    public function blockade(array $posts): bool
    {
        $routes = $this->world->roads()->routes();
        $covered = 0;
        foreach ($routes as $route) {
            foreach ($posts as $post) {
                if (\in_array($post->pos(), $route->cells, false)) {
                    ++$covered;
                    break;
                }
            }
        }

        return $covered >= min($this->balance->blockadeRoads, \count($routes));
    }
}
