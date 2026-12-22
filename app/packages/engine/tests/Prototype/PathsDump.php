<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Band\Band;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Rules\Movement\Explorer;
use Poka\Engine\Rules\Movement\Pathfinder;
use Poka\Engine\Rules\Movement\RiskMap;
use Poka\Engine\Tests\Support\Scenario;

/**
 * Знание после блужданий, риск, пути и разведка — в том же виде, что у dump_paths.py.
 */
final class PathsDump
{
    /** Идти ли через неизвестное и вес риска. */
    private const MODES = [[true, 0.0], [false, 0.0], [true, 0.2], [true, 0.5], [true, 0.6], [false, 1.0]];

    public static function ofSeed(int $seed): string
    {
        $season = new SeasonStart($seed);
        $random = SeededRandom::fromSeed($seed + 1_000_000);
        $pathfinder = new Pathfinder($season->balance);
        $explorer = new Explorer($season->balance, $pathfinder);
        $lines = [];
        foreach ($season->bands as $band) {
            self::wander($season, $band, $random);
            $lines[] = 'дружина '.$band->id().' '.SeasonStart::cell($band->pos()->key());
            array_push($lines, ...SeasonStart::knowledge($band));
            for ($i = 0; $i < 6; ++$i) {
                $goal = self::randomCell($random);
                foreach (self::MODES as [$throughUnknown, $riskWeight]) {
                    $found = $pathfinder->find($band->knowledge(), $band->pos(), static fn (int $key): bool => $key === $goal, $throughUnknown, $riskWeight);
                    $lines[] = 'путь '.SeasonStart::cell($goal).' '.(null === $found
                        ? 'нет'
                        : \sprintf('%s %.6f', SeasonStart::cell($found['path'][0]->key()), $found['cost']));
                }
            }
            $riskMap = new RiskMap($season->balance, $band->knowledge());
            for ($i = 0; $i < 10; ++$i) {
                $key = self::randomCell($random);
                $lines[] = \sprintf('риск %s %.6f', SeasonStart::cell($key), $riskMap->risk($key));
            }
            foreach (['смело' => Nrav::Firm, 'осторожно' => Nrav::Quiet] as $how => $nrav) {
                Scenario::nrav($band, $nrav);
                foreach (Side::cases() as $side) {
                    $path = $explorer->path($band, $side);
                    $lines[] = 'разведка '.$how.' '.(null === $path
                        ? 'нет'
                        : SeasonStart::cell($path[\count($path) - 1]->key()).' '.SeasonStart::cell($path[0]->key()));
                }
            }
            // Дальше по списку дым этой дружины должен быть виден, как в прототипе.
            Scenario::nrav($band, Nrav::Firm);
        }
        $lines[] = 'random '.$random->int(0, 0xFFFFFFFE);

        return implode("\n", $lines)."\n";
    }

    private static function wander(SeasonStart $season, Band $band, SeededRandom $random): void
    {
        $knowledge = $band->knowledge();
        for ($i = 0; $i < 40; ++$i) {
            $ways = array_values(array_filter(
                $band->pos()->neighbours4($season->world->size()),
                static fn (Cell $cell): bool => true === $knowledge->terrain($cell)?->passable(),
            ));
            if ([] === $ways) {
                continue;
            }
            $band->arrive($random->pick($ways));
            $season->reveal->around($band, $season->bands, 0);
            if (null !== $season->world->dangerAt($band->pos())) {
                $knowledge->markDanger($band->pos());
            }
        }
    }

    private static function randomCell(SeededRandom $random): int
    {
        $x = $random->int(0, 25);

        return (new Cell($x, $random->int(0, 25)))->key();
    }
}
