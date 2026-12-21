<?php

declare(strict_types=1);

namespace Poka\Engine\Engine;

/**
 * Все числа правил. Размер карты — параметр: тесты собирают маленькие миры.
 */
final readonly class Balance
{
    private const MIN_BANDS = 8;
    private const MAX_PLAYERS = 16;

    public function __construct(
        // 02. Время
        public int $ticksPerDay = 144,
        public int $days = 14,
        public float $dayMultiplierStep = 0.25,

        // 01. Мир. Леса, болота и горы — на каждые 324 клетки карты
        public int $mapSize = 26,
        public int $bandCount = 8,
        public int $worldAttempts = 300,
        public int $forestsPerArea = 12,
        public int $forestGrowth = 14,
        public int $swampsPerArea = 3,
        public int $swampGrowth = 6,
        public int $ridgesPerArea = 4,
        public int $ridgeLengthMin = 3,
        public int $ridgeLengthMax = 6,
        public int $startAttempts = 5000,
        public int $startMinDistance = 8,
        public int $capitalAttempts = 5000,
        public int $capitalMinEdge = 3,
        public int $capitalMinStartDistance = 10,
        public int $villageAttempts = 2000,
        public int $villageCount = 12,
        public int $villageMinDistance = 4,
        public int $villageMinCapitalDistance = 3,
        public int $marketCount = 4,
        public int $marketMinDistance = 7,
        public int $roadCount = 3,
        public int $roadMinDistance = 6,
        public float $roadGap = 0.3,
        public float $dangerShare = 0.10,
        public int $dangerMinStartDistance = 2,
        public float $forestStock = 30.0,

        // 03. Дружина
        public int $startPeople = 3,
        public float $startSilver = 45.0,
        public float $fursPerPerson = 10.0,
        public float $upkeep = 5.0,
        public int $unpaidDaysToFallApart = 2,
        public int $wipesToOut = 2,
        public int $respawnPeople = 2,

        // 06. Движение: цены и оценки — в тиках пути
        public int $unknownCellCost = 12,
        public float $riskCost = 20.0,
        public float $blindRisk = 0.12,
        public float $explainedOmenShare = 0.5,
        public float $exploreRiskWeight = 1.0,
        public int $exploreStepCost = 10,
        public float $exploreRiskCost = 60.0,
        public float $exploreUnknownBonus = 3.0,
        public float $exploreRoadBonus = 40.0,
        public float $exploreSideBonus = 6.0,

        // 07. Знание и видимость
        public int $capitalSight = 2,
        public float $stealthNotice = 0.5,

        // 09. Торг
        public float $furPrice = 4.0,
        public float $villagePriceShare = 0.5,
        public float $priceFloor = 0.4,
        public float $priceSaturation = 120.0,

        // 11. Лечение: здоровья за тик
        public float $healRate = 20.0,
        public float $healCost = 1.0,
        public float $campHeal = 1.5,
        public float $naturalHeal = 0.3,
        public float $healedHealth = 90.0,

        // 12. Гиблые места
        public float $badlyHurtHealth = 40.0,
    ) {
    }

    /**
     * Дружин не меньше восьми: пустые места занимают боты. Когда людей больше, карта растёт вместе с ними,
     * чтобы на дружину приходилось столько же земли, деревень и торгов.
     */
    public static function forPlayers(int $players): self
    {
        if ($players < 1 || $players > self::MAX_PLAYERS) {
            throw new \InvalidArgumentException(\sprintf('В сезон берут от 1 до %d человек, а не %d.', self::MAX_PLAYERS, $players));
        }
        $base = new self();
        $bands = max(self::MIN_BANDS, $players);
        $scale = $bands / self::MIN_BANDS;

        return $base->with([
            'bandCount' => $bands,
            'mapSize' => (int) round($base->mapSize * sqrt($scale)),
            'villageCount' => (int) ($base->villageCount * $scale),
            'marketCount' => (int) ($base->marketCount * $scale),
        ]);
    }

    /** @param array<string, int|float> $overrides имя числа → новое значение */
    public function with(array $overrides): self
    {
        return new self(...array_merge(get_object_vars($this), $overrides));
    }

    public function seasonTicks(): int
    {
        return $this->days * $this->ticksPerDay;
    }
}
