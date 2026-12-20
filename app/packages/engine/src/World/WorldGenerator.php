<?php

declare(strict_types=1);

namespace Poka\Engine\World;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Random\RandomSource;

/**
 * Ведёт строителя по шагам 1–12 и начинает заново, если карта не сложилась.
 */
final readonly class WorldGenerator
{
    public function __construct(private Balance $balance)
    {
    }

    /** @throws WorldNotBuilt если не вышло ни с одной попытки */
    public function generate(RandomSource $random): World
    {
        $lastFailure = null;
        for ($attempt = 0; $attempt < $this->balance->worldAttempts; ++$attempt) {
            try {
                return $this->attempt($random);
            } catch (WorldNotBuilt $failure) {
                $lastFailure = $failure;
            }
        }

        throw new WorldNotBuilt(\sprintf('Карта не построилась за %d попыток.', $this->balance->worldAttempts), previous: $lastFailure);
    }

    /** Порядок шагов — часть правил: от него зависят обращения к случаю. */
    private function attempt(RandomSource $random): World
    {
        return WorldBuilder::onField($this->balance, $random)
            ->growForests()
            ->growSwamps()
            ->raiseRidges()
            ->placeStarts()
            ->placeCapital()
            ->placeVillages()
            ->chooseMarkets()
            ->layRoads()
            ->scatterDangers()
            ->checkCapitalReachable()
            ->build();
    }
}
