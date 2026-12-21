<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Support;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Person;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\PlanCursor;
use Poka\Engine\World\Capital;
use Poka\Engine\World\DangerKind;
use Poka\Engine\World\ForestStock;
use Poka\Engine\World\RoadNetwork;
use Poka\Engine\World\Route;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\Village;
use Poka\Engine\World\World;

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

    /**
     * Мир по рисунку: V — торговые сёла, C — столица (не нарисована — стоит за краем карты).
     *
     * @param list<string>                  $rows
     * @param list<array{Cell, DangerKind}> $dangers
     * @param list<Route>                   $routes
     * @param float                         $furs    мехов в каждой клетке леса
     */
    public static function world(array $rows, array $dangers = [], array $routes = [], float $furs = 30.0): World
    {
        $terrain = self::terrain(...$rows);
        $capital = new Cell(200, 200);
        $villages = [];
        $forest = [];
        foreach ($terrain as $y => $row) {
            foreach ($row as $x => $kind) {
                if (Terrain::Forest === $kind) {
                    $forest[] = new Cell($x, $y);
                }
                if (Terrain::Capital === $kind) {
                    $capital = new Cell($x, $y);
                } elseif (Terrain::Village === $kind) {
                    $villages[] = new Village(new Cell($x, $y), 'Село', true);
                }
            }
        }
        $byCell = [];
        foreach ($dangers as [$cell, $kind]) {
            $byCell[$cell->key()] = $kind;
        }

        return new World($terrain, [], new Capital($capital), $villages, new RoadNetwork($routes, $capital), $byCell, ForestStock::full($forest, $furs));
    }

    /** Дружина, где у каждого своё здоровье; людей зовут А, Б, В… */
    /** Дружина с пустым наказом и этим нравом. */
    public static function nrav(Band $band, Nrav $nrav): void
    {
        $band->follow(new PlanCursor(new Order($nrav, []), 0, $band->pos()));
    }

    public static function band(Cell $at, float ...$healths): Band
    {
        return self::numberedBand(0, $at, ...$healths);
    }

    public static function numberedBand(int $id, Cell $at, float ...$healths): Band
    {
        $band = new Band($id, 'Князь', $at);
        foreach (array_values($healths) as $i => $health) {
            $person = new Person(mb_substr('АБВГДЕЖЗ', $i, 1), 'молчун');
            $person->hurt(100 - $health);
            $band->addPerson($person);
        }

        return $band;
    }

    /** @return list<float> */
    public static function healths(Band $band): array
    {
        return array_map(static fn (Person $person): float => round($person->health(), 9), $band->people());
    }
}
