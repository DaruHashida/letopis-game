<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Gait;

/**
 * Дружина: люди, добыча, место и путь. Что с ней случается, решают правила, а не она сама.
 */
final class Band
{
    /** @var list<Person> */
    private array $people = [];

    private float $furs = 0.0;
    private Cell $pos;
    private ?Cell $prev = null;
    private ?Transit $transit = null;
    private Gait $gait = Gait::Normal;
    private bool $hidden = false;
    private ?int $stuckUntil = null;
    private int $wipes = 0;
    private bool $out = false;
    private bool $awaitsRespawn = false;
    private bool $grace = false;
    private int $unpaidDays = 0;

    private readonly Knowledge $knowledge;
    private readonly Memory $memory;
    private readonly GloryLedger $glory;

    public function __construct(
        private readonly int $id,
        private readonly string $prince,
        private readonly Cell $start,
        private float $silver = 0.0,
    ) {
        $this->pos = $start;
        $this->knowledge = new Knowledge();
        $this->memory = new Memory();
        $this->glory = new GloryLedger();
    }

    public function id(): int
    {
        return $this->id;
    }

    public function prince(): string
    {
        return $this->prince;
    }

    public function knowledge(): Knowledge
    {
        return $this->knowledge;
    }

    public function memory(): Memory
    {
        return $this->memory;
    }

    public function glory(): GloryLedger
    {
        return $this->glory;
    }

    /** @return list<Person> */
    public function people(): array
    {
        return $this->people;
    }

    public function size(): int
    {
        return \count($this->people);
    }

    public function isEmpty(): bool
    {
        return [] === $this->people;
    }

    /** Сила S: три здоровых человека — 3,0. */
    public function strength(): float
    {
        return $this->totalHealth() / 100;
    }

    public function averageHealth(): float
    {
        return $this->isEmpty() ? 0.0 : $this->totalHealth() / $this->size();
    }

    /** Сколько мехов войдёт в мешки. */
    public function capacity(Balance $balance): float
    {
        return $this->size() * $balance->fursPerPerson;
    }

    /** Серебро сверх жалованья на ближайший вечер; бывает и меньше нуля. */
    public function freeSilver(Balance $balance): float
    {
        return $this->silver - $this->size() * $balance->upkeep;
    }

    public function addPerson(Person $person): void
    {
        $this->people[] = $person;
    }

    /** @param list<Person> $people */
    public function replacePeople(array $people): void
    {
        $this->people = $people;
    }

    /** @return list<string> имена погибших */
    public function removeDead(): array
    {
        $dead = [];
        $alive = [];
        foreach ($this->people as $person) {
            if ($person->isDead()) {
                $dead[] = $person->name();
            } else {
                $alive[] = $person;
            }
        }
        $this->people = $alive;

        return $dead;
    }

    public function furs(): float
    {
        return $this->furs;
    }

    public function changeFurs(float $delta): void
    {
        $this->furs = self::notNegative($this->furs + $delta, 'Мехов');
    }

    public function silver(): float
    {
        return $this->silver;
    }

    public function changeSilver(float $delta): void
    {
        $this->silver = self::notNegative($this->silver + $delta, 'Серебра');
    }

    public function pos(): Cell
    {
        return $this->pos;
    }

    /** Откуда пришли; у только что собранной дружины — ниоткуда. */
    public function prev(): ?Cell
    {
        return $this->prev;
    }

    public function transit(): ?Transit
    {
        return $this->transit;
    }

    public function setOut(Transit $transit): void
    {
        $this->transit = $transit;
    }

    public function isMoving(): bool
    {
        return null !== $this->transit;
    }

    /** Занимает клетку, к которой шла. До этого дружина стоит там, откуда вышла. */
    public function arrive(Cell $cell): void
    {
        $this->prev = $this->pos;
        $this->pos = $cell;
        $this->transit = null;
    }

    public function gait(): Gait
    {
        return $this->gait;
    }

    public function changeGait(Gait $gait): void
    {
        $this->gait = $gait;
    }

    public function isStealthy(): bool
    {
        return Gait::Stealth === $this->gait;
    }

    /** Сидит в засаде. */
    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function hide(): void
    {
        $this->hidden = true;
    }

    public function comeOut(): void
    {
        $this->hidden = false;
    }

    /** Тик, до которого дружина выбирается из беды. */
    public function stuckUntil(): ?int
    {
        return $this->stuckUntil;
    }

    public function getStuck(int $untilTick): void
    {
        $this->stuckUntil = $untilTick;
    }

    public function unpaidDays(): int
    {
        return $this->unpaidDays;
    }

    public function payUpkeep(float $cost): void
    {
        $this->changeSilver(-$cost);
        $this->unpaidDays = 0;
    }

    /** Отдаёт последнее серебро в счёт жалованья. */
    public function failUpkeep(): void
    {
        $this->silver = 0.0;
        ++$this->unpaidDays;
    }

    /** Первый вечер после возрождения — без жалованья; поблажка даётся один раз. */
    public function useGrace(): bool
    {
        $had = $this->grace;
        $this->grace = false;

        return $had;
    }

    public function wipes(): int
    {
        return $this->wipes;
    }

    public function isOut(): bool
    {
        return $this->out;
    }

    public function awaitsRespawn(): bool
    {
        return $this->awaitsRespawn;
    }

    /** Теряет всё, что было с собой. Знание карты остаётся: воевода тот же. */
    public function perish(bool $forever): void
    {
        ++$this->wipes;
        $this->glory->halve();
        $this->people = [];
        $this->furs = 0.0;
        $this->silver = 0.0;
        $this->transit = null;
        $this->hidden = false;
        $this->out = $forever;
        $this->awaitsRespawn = !$forever;
    }

    /** @param list<Person> $people */
    public function rise(array $people): void
    {
        $this->people = $people;
        $this->pos = $this->start;
        $this->prev = null;
        $this->unpaidDays = 0;
        $this->grace = true;
        $this->awaitsRespawn = false;
    }

    private function totalHealth(): float
    {
        $total = 0.0;
        foreach ($this->people as $person) {
            $total += $person->health();
        }

        return $total;
    }

    private static function notNegative(float $amount, string $what): float
    {
        if ($amount < 0) {
            throw new \DomainException($what.' не бывает меньше нуля.');
        }

        return $amount;
    }
}
