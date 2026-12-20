<?php

declare(strict_types=1);

namespace Poka\Engine\World;

enum DangerKind: string
{
    case Bear = 'медведь';
    case Wolves = 'волки';
    case Abatis = 'засека';
    case Ravine = 'овраг';
    case Quagmire = 'трясина';
    case IceHole = 'полынья';

    /** @return list<self> что водится на этой местности; порядок важен для случая */
    public static function forTerrain(Terrain $terrain): array
    {
        return match ($terrain) {
            Terrain::Forest => [self::Wolves, self::Bear, self::Abatis],
            Terrain::Field => [self::Wolves, self::Ravine],
            Terrain::Swamp => [self::Quagmire, self::IceHole],
            default => [],
        };
    }

    public function effect(): DangerEffect
    {
        return match ($this) {
            self::Bear => new DangerEffect(60, 110, 0, 6),
            self::Wolves => new DangerEffect(30, 60, 8, 18),
            self::Abatis => new DangerEffect(20, 45, 5, 15, delayTicks: 18),
            self::Ravine => new DangerEffect(40, 80, 5, 10, delayTicks: 12),
            self::Quagmire, self::IceHole => new DangerEffect(50, 100, 5, 10, furShareLost: 0.5, delayTicks: 6),
        };
    }

    /** @return non-empty-list<string> приметы в соседней клетке */
    public function omens(): array
    {
        return match ($this) {
            self::Bear => ['на соснах содрана кора', 'в чаще обглоданные кости'],
            self::Wolves => ['снег исчерчен волчьими следами', 'неподалёку выли волки', 'обглоданная туша лося'],
            self::Abatis => ['лес завален крест-накрест', 'из-под снега торчат колья'],
            self::Ravine => ['снег проседает под ногами', 'заметённые промоины'],
            self::Quagmire => ['кочки уходят из-под ног', 'вмёрзшие в лёд сани'],
            self::IceHole => ['лёд трещит, проступает чёрная вода', 'над снегом курится пар'],
        };
    }
}
