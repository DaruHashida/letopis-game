<?php

declare(strict_types=1);

namespace App\Simulation;

use App\Season\SeasonSetup;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Event\EventType;

/**
 * Прогон сезонов ботов (ТЗ 8.1): доля побед по стилям, доля сезонов с найденной столицей, бои и выбывшие в среднем на сезон.
 */
final class SimulationRunner
{
    /**
     * Числа баланса, которые можно подменить в прогоне: имя в духе ТЗ (HUNT_RATE) → поле Balance (huntRate) и его тип.
     *
     * @return array<string, array{string, string}>
     */
    public static function overridable(): array
    {
        $names = [];
        foreach ((new \ReflectionMethod(Balance::class, '__construct'))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && \in_array($type->getName(), ['int', 'float'], true)) {
                $names[strtoupper((string) preg_replace('/[A-Z]/', '_$0', $parameter->getName()))] = [$parameter->getName(), $type->getName()];
            }
        }

        return $names;
    }

    /**
     * @param list<string>|null        $roster    стили по местам; null — как в game:simulate, по сиду
     * @param array<string, int|float> $overrides HUNT_RATE → 0.6
     *
     * @return array{seasons: int, wins: array<string, float>, capital_found: float, battles: float, out: float}
     */
    public function run(int $seasons, int $seed, ?array $roster, array $overrides): array
    {
        $names = self::overridable();
        $fields = [];
        foreach ($overrides as $name => $value) {
            [$field] = $names[$name] ?? throw new \InvalidArgumentException("Нет числа баланса {$name}.");
            $fields[$field] = $value;
        }
        // Типы полей проверены при приёме заявки: целые — целыми.
        $balance = (new \ReflectionClass(Balance::class))->newInstanceArgs($fields);
        $wins = array_fill_keys(array_map(static fn (BotStyle $style): string => $style->name(), BotStyles::all()), 0);
        $found = $battles = $out = 0;
        for ($i = 0; $i < $seasons; ++$i) {
            $bots = null === $roster ? SeasonSetup::bots($seed + $i) : array_map(BotStyles::byName(...), $roster);
            $game = SeasonSetup::build($balance, $seed + $i, $bots);
            foreach ($game->advanceTo($balance->seasonTicks()) as $event) {
                $battles += (int) (EventType::BattleFought === $event->type());
                $out += (int) (EventType::Out === $event->type());
            }
            ++$wins[$bots[$game->winner()->id()]->name()];
            $found += (int) $game->world()->capital()->isFound();
        }

        return [
            'seasons' => $seasons,
            'wins' => array_map(static fn (int $won): float => round(100 * $won / $seasons, 1), $wins),
            'capital_found' => round(100 * $found / $seasons, 1),
            'battles' => round($battles / $seasons, 1),
            'out' => round($out / $seasons, 1),
        ];
    }
}
