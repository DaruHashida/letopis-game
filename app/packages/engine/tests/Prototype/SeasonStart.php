<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Prototype;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Rules\Economy\Market;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\Rules\Life\Muster;
use Poka\Engine\World\World;
use Poka\Engine\World\WorldGenerator;

/**
 * Сезон в момент создания — то же, что season() в common.py.
 */
final readonly class SeasonStart
{
    public Balance $balance;
    public SeededRandom $random;
    public World $world;
    public Newcomers $newcomers;
    public Reveal $reveal;

    /** @var list<Band> */
    public array $bands;

    public function __construct(int $seed)
    {
        $this->balance = new Balance();
        $this->random = SeededRandom::fromSeed($seed);
        $this->world = (new WorldGenerator($this->balance))->generate($this->random);
        $this->newcomers = new Newcomers($this->random);
        $this->reveal = new Reveal($this->balance, $this->world, new Market($this->balance));
        $this->bands = (new Muster($this->balance, $this->newcomers, $this->reveal))->gather($this->world);
    }

    /** @return list<string> */
    public static function knowledge(Band $band): array
    {
        $knowledge = $band->knowledge();
        $map = $learned = $visited = $signs = $prices = [];
        foreach ($knowledge->terrains() as $key => $terrain) {
            $map[] = self::cell($key).$terrain->value;
        }
        $known = $knowledge->terrains();
        ksort($known);
        foreach (array_keys($known) as $key) {
            $cell = Cell::fromKey($key);
            $learned[] = self::cell($key).':'.$knowledge->learnedAt($cell);
            if (null !== $sign = $knowledge->signs($cell)) {
                $visited[] = self::cell($key);
                $signs[] = \sprintf('%s:%d%d%d', self::cell($key), $sign->dangerNear, $sign->stones, $sign->smoke);
            }
            if (null !== $price = $knowledge->priceSeen($cell)) {
                $prices[] = \sprintf('%s:%d:%.6f', self::cell($key), $price->tick, $price->price);
            }
        }

        return [
            'карта '.implode(' ', $map),
            'узнали '.implode(' ', $learned),
            'побывали '.implode(' ', $visited),
            'приметы '.implode(' ', $signs),
            'цены '.implode(' ', $prices),
            'столица '.(int) $knowledge->capitalKnown(),
        ];
    }

    public static function cell(int $key): string
    {
        $cell = Cell::fromKey($key);

        return $cell->x.','.$cell->y;
    }
}
