<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Band\Person;

/**
 * Дружины сразу после создания сезона — в том же виде, что у dump_bands.py.
 */
final class BandsDump
{
    public static function ofSeed(int $seed): string
    {
        $season = new SeasonStart($seed);
        $lines = [];
        foreach ($season->bands as $band) {
            $lines[] = \sprintf('дружина %d %s %d,%d серебро %.6f', $band->id(), $band->prince(), $band->pos()->x, $band->pos()->y, $band->silver());
            $lines[] = 'люди '.implode(' ', array_map(
                static fn (Person $person): string => \sprintf('%s(%s):%.6f', $person->name(), $person->trait(), $person->health()),
                $band->people(),
            ));
            array_push($lines, ...SeasonStart::knowledge($band));
        }
        $lines[] = 'random '.$season->random->int(0, 0xFFFFFFFE);

        return implode("\n", $lines)."\n";
    }
}
