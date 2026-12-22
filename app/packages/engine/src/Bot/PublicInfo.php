<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\World\World;

/**
 * Что пишет канал: кто держит столицу, перекрыты ли к ней дороги, сколько вчера продали в каждой деревне.
 */
final readonly class PublicInfo
{
    /** @param array<int, float> $soldYesterday ключ клетки деревни → продано мехов */
    public function __construct(
        public ?int $holderId,
        public bool $blockade,
        public array $soldYesterday,
    ) {
    }

    public static function of(World $world): self
    {
        $sold = [];
        foreach ($world->villages() as $village) {
            $sold[$village->cell()->key()] = $village->soldYesterday();
        }

        return new self($world->capital()->holderId(), $world->capital()->isBlockaded(), $sold);
    }
}
