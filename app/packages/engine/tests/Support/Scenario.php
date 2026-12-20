<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Support;

use Poka\Engine\World\Terrain;

/**
 * Собирает маленький мир из рисунка.
 */
final class Scenario
{
    /** @return non-empty-list<non-empty-list<Terrain>> */
    public static function terrain(string ...$rows): array
    {
        $terrain = [];
        foreach ($rows as $row) {
            if ('' === $row) {
                throw new \LogicException('В строке карты должна быть хотя бы одна клетка.');
            }
            $terrain[] = array_map(Terrain::from(...), str_split($row));
        }
        if ([] === $terrain) {
            throw new \LogicException('Нарисуйте хотя бы одну строку карты.');
        }

        return $terrain;
    }
}
