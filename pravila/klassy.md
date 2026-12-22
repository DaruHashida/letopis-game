# Классы и паттерны

Здесь — как разложить правила из файлов 01–23 по классам PHP 8.3. Сначала движок (пакет `poka/engine`), в конце коротко — приложение на Symfony.

## 1. Восемь решений, на которых всё держится

1. **Движок — чистый PHP.** Пакет `poka/engine` не знает о Symfony, Doctrine, Telegram, базе и времени на часах. Его можно запустить из `bin/` и прогнать 300 сезонов за минуты.
2. **Состояние отдельно от правил.** Сущности (`World`, `Band`, `Knowledge`) хранят данные и следят за своими инвариантами. Правила — классы без состояния: получают состояние, меняют его, пишут события. Одно правило из этой папки — один класс — один набор тестов.
3. **Тик — конвейер фаз** в порядке из [02-vremya-i-tik.md](02-vremya-i-tik.md). Порядок задаётся в одном месте — в списке фаз.
4. **Решение отдельно от исполнения.** В фазе решений воевода только выдаёт намерение-объект. Исполняют его фазы встреч и мирных дел. Так все дружины решают по одной и той же картине мира. Иначе первая по id видела бы мир, который уже поменяли до неё.
5. **Случай — только через интерфейс** `RandomSource`. В движке нет `rand()`, `mt_rand()`, `time()`, `new DateTime()`. В тестах — генератор, который отдаёт заранее заданные числа.
6. **Каждая дружина решает по своему знанию.** Обработчики шагов, нрав и боты читают `Knowledge`, а не `World`. Ботам доступен только `BandView` — подсмотреть настоящую карту они не могут.
7. **Всё, о чём пишет летопись, — события.** Движок текстов не пишет: отдаёт список событий за тик, а летопись в приложении их слушает.
8. **Снимок — целиком.** Всё изменяемое состояние, включая состояние генератора случая и все накопители дробей, сохраняется в массив и восстанавливается из него без потерь.

## 2. Дерево пакета

```
packages/engine/src/
├── Geometry/
│   ├── Cell.php               x, y; cheb(), manh(), neighbours4(), neighbours8()
│   └── Side.php               enum: 8 сторон; vector(); between(Cell, Cell)
├── World/
│   ├── Terrain.php            enum F W S M R V C; baseMoveTime(), passable(), allows(Action)
│   ├── World.php              карта, деревни, дороги, опасности, леса, столица
│   ├── Village.php            клетка, имя, торг; soldToday, soldYesterday, hiredToday; closeDay()
│   ├── RoadNetwork.php        трассы; next(Cell): ?Cell; isOnRoute(Cell)
│   ├── DangerKind.php         enum: медведь … полынья; effect(); omens()
│   ├── DangerEffect.php       удар, по остальным, доля мехов, задержка
│   ├── ForestStock.php        клетка → мехов осталось
│   ├── Capital.php            клетка, holderId, walls, foundBy, siegeTicks, besieged, blockade, announceAt
│   ├── OldTimersWords.php     сторона и даль от деревни до столицы
│   ├── DistanceBand.php       enum: меньше дня … два дня и больше
│   ├── WorldBuilder.php       шаги построения 1–12 из 01-mir.md
│   └── WorldGenerator.php     до 300 попыток, вызывает шаги по порядку
├── Band/
│   ├── Band.php               дружина: люди, меха, серебро, место, путь, флаги
│   ├── Person.php             имя, здоровье, примета
│   ├── Transit.php            куда идём, тиков осталось
│   ├── Knowledge.php          своя карта, приметы, опасности, выбитые леса, цены, слова стариков
│   ├── CellSigns.php          худое место, камни, дым
│   ├── Memory.php             кто побил, кто платил, обидчик
│   ├── Grudge.php             обидчик: id, с какого тика
│   ├── GloryLedger.php        слава: итог, по источникам, накопители дробей
│   ├── GlorySource.php        enum: открытие, победы, отнятая, столица, осада, дань, мыт
│   └── Activity.php           enum занятий: промышляет, продаёт, в засаде, берёт пошлину, осаждает…
├── Order/
│   ├── Order.php              нрав и до трёх шагов
│   ├── OrderStep.php          куда, что, до, сколько
│   ├── StepTarget.php         вид «куда» и его данные (клетка, сторона, id дружины)
│   ├── TargetKind.php         enum: место, столица, сторона, дорога
│   ├── Action.php             enum: 16 действий
│   ├── Deadline.php           enum: до утра 66, до полудня 90, до вечера 138, пока
│   ├── Nrav.php               enum: тихо, твёрдо, лихо; fleeRatio(), gait(), behaviour()
│   ├── Gait.php               enum: обычный 1,0, скрытный 1,15
│   ├── OrderValidator.php     таблица «куда → что» из 04-nakaz.md
│   ├── OrderTextParser.php    «/наказ …» → Order
│   ├── PlanCursor.php         номер шага, t₀, нанято в шаге, состояния шагов
│   └── StepStatus.php         enum: ждёт, идёт, сделан, истёк, не вышло
├── Spec/                      условия: изранены, богаты, можно нанять, можно засаду здесь…
├── Decision/
│   ├── Voevoda.php            цепочка правил 05-voevoda-sam.md
│   ├── DecisionRule.php       интерфейс
│   ├── Rule/                  InTrouble, SelfHeal, NravReaction, FollowOrder, AfterOrder
│   ├── PlanFollower.php       алгоритм шагов «по кругу» из 04-nakaz.md
│   ├── HoldRoutine.php        распорядок держателя
│   └── Intent/                Intent, MoveIntent, StayIntent, AttackIntent, DemandIntent,
│                              FleeIntent, AttackMode, TollKind
├── Step/
│   ├── StepHandler.php        интерфейс: intent(), isDone()
│   ├── StepHandlers.php       выбор обработчика по виду «куда» и действию
│   ├── ShyGuard.php           обход обидчика — обёртка над любым обработчиком
│   └── Handler/               HuntHandler, SellHandler, SellAndHireHandler, HireHandler,
│                              HealHandler, AskHandler, AmbushHandler, TollPostHandler,
│                              WaitHandler, RestHandler, ExploreHandler, RoadHandler,
│                              TakeCapitalHandler, SiegeHandler, HoldHandler
├── Rules/                     правила без состояния
│   ├── Movement/              Pathfinder, RiskMap, Explorer, MoveTime, FleeCell
│   ├── Knowledge/             Reveal, Visibility
│   ├── Economy/               Hunting, Market, Hiring, Healing, Asking
│   ├── Hazard/                Dangers
│   ├── Nrav/                  NravBehaviour, QuietNrav, FirmNrav, BoldNrav, Response
│   ├── Conflict/              Encounter, BattleResolver, Loot, TollCollector, MytCollector,
│   │                          Retreat
│   ├── Capital/               Ownership, CapitalIncome, Siege, RoadPosts (посты на дорогах и блокада), Walls
│   └── Life/                  Upkeep, Wipe, Respawn
├── Engine/
│   ├── Game.php               корень: мир, дружины, часы, случай, баланс, журнал
│   ├── Clock.php              тик → день, час, минута суток, множитель дня
│   ├── Balance.php            все числа; default(), with(array)
│   ├── TickContext.php        что живёт один тик: вошедшие, сидевшие в засаде, видимость,
│   │                          намерения, занятые
│   ├── TickRunner.php         прогоняет фазы по порядку
│   └── Phase/                 TickPhase; MytDayPhase, EveningPhase, HintPhase, AnnouncePhase,
│                              MovementPhase, VisibilityPhase, DecisionPhase, EncounterPhase,
│                              PeacefulPhase, CapitalPhase
├── Event/
│   ├── GameEvent.php          интерфейс: tick(), type(), payload()
│   ├── EventType.php          enum всех типов
│   ├── EventLog.php           record(), drain()
│   └── Type/                  по классу на тип: BattleFought, DangerHit, Sold, Hired, NoHire,
│                              EmptyWood, Asked, HintSpoken, Met, Escaped, TollPaid,
│                              TollRefused, MytDay, CapitalFound, Announced,
│                              CapitalTaken, WallsRaised, WallsBurned, TynBuilt, Intercepted, Deserted,
│                              Wiped, Out, Respawned, StepChanged, ShySkipped, BlockadeChanged, Starved, LeftCity,
│                              BeastAttacked, Entered, Hunted
├── Bot/
│   ├── BotStyle.php           интерфейс: order(BandView, PublicInfo, RandomSource): Order
│   ├── BandView.php           только чтение: своё знание и свои числа
│   ├── PublicInfo.php         что пишет канал: держатель, где вчера продали больше
│   ├── OrderAdvisor.php       замыслы на вечер: какие подходят, слова выгоды и риска (24)
│   ├── PlanIdea.php           замысел: стиль, наказ, три строки воеводы
│   ├── BotKit.php             общие приёмы: ремесло, поиск столицы, засадный план
│   ├── BotStyles.php          имя стиля → объект
│   ├── Bots.php               боты сезона: стиль по id дружины и их генератор случая
│   └── Style/                 Householder, Trailblazer, Besieger, Raider, Publican,
│                              Hunter, Patient, RandomStyle
├── Random/
│   ├── RandomSource.php       интерфейс
│   └── SeededRandom.php       Randomizer + Mt19937, сериализуется
└── Snapshot/
    └── SnapshotSerializer.php Game ↔ массив, версия формата
tests/
├── Support/Scenario.php       сборка маленького мира из ASCII для тестов
├── Support/ScriptedRandom.php случай по списку
└── …                          по папке на каждую папку src
```

Около 160 классов. Большинство — по 20–60 строк. Крупные: `PlanFollower`, `EncounterPhase`, `BattleResolver`, `Pathfinder`, `WorldBuilder`, `BotKit`.

## 3. Главные сущности

### Band — дружина

| Поле | Тип | Откуда правило |
| --- | --- | --- |
| `id`, `prince` | int, string | — |
| `people` | `list<Person>` | 03 |
| `furs`, `silver` | float | 03, 08, 09 |
| `pos`, `prev`, `start` | `Cell`, `?Cell`, `Cell` | 06 |
| `transit` | `?Transit` | 02, 06 |
| `activity` | `Activity` | 05, 17, 20 |
| `hidden` | bool | 16 |
| `stuckUntil` | ?int | 12 |
| `wallWork` | ?int — тиков работы осталось | 20 |
| `order`, `cursor` | `Order`, `PlanCursor` | 04 |
| `knowledge` | `Knowledge` | 07 |
| `memory` | `Memory` | 13, 15, 19 |
| `glory` | `GloryLedger` | 22 |
| `wipes`, `out`, `respawnPending`, `grace`, `unpaidDays` | | 03 |
| `mytToday`, `noHireLogged` | | 10, 17 — для событий без повторов |

Методы — только про себя: `strength()`, `averageHealth()`, `capacity()`, `freeSilver(): float`, `isEmpty()`, `addPerson(Person)`, `removeDead(): list<string>`, `damageEach(callable)`. Никаких «напасть» или «продать» — это правила.

### Knowledge — что знает дружина

`terrain(Cell): ?Terrain`, `visited(Cell): bool`, `signs(Cell): ?CellSigns`, `isKnownDanger(Cell)`, `isDepleted(Cell)`, `priceSeen(Village): ?PriceSeen`, `capitalKnown()`, `heardWords(Village)`, `capitalSeen(): ?WallsSeen`. Методы изменения вызывает только `Reveal` и несколько правил: `markDanger`, `markDepleted`, `learnCapital`, `hearWords`, `rememberWalls`.

### Game — корень

```php
final class Game
{
    public function __construct(
        private readonly Balance $balance,
        private readonly World $world,
        /** @var array<int, Band> по id */
        private array $bands,
        private readonly Clock $clock,
        private readonly RandomSource $random,
        private readonly EventLog $events,
    ) {}

    public function submitOrder(int $bandId, Order $order): void;   // вступит в силу в 21:00

    /** @return list<GameEvent> события всех пройденных тиков */
    public function advanceTo(int $tick, TickRunner $runner): array;

    public function isOver(): bool;
    public function result(): SeasonResult;
}
```

Приложение (Symfony) работает с движком только через `Game`, `SnapshotSerializer`, `OrderValidator`, `OrderTextParser`, `BotStyles` и события. Это фасад движка.

## 4. Ключевые интерфейсы

```php
interface RandomSource
{
    public function float(): float;                       // [0, 1)
    public function uniform(float $lo, float $hi): float;
    public function int(int $min, int $max): int;         // включительно
    public function chance(float $p): bool;               // float() < $p
    /** @template T @param non-empty-list<T> $items @return T */
    public function pick(array $items): mixed;
    /** @template T @param list<T> $items @return list<T> */
    public function shuffle(array $items): array;
}

final class SeededRandom implements RandomSource
{
    private readonly Randomizer $r;

    public function __construct(private readonly Mt19937 $engine)
    {
        $this->r = new Randomizer($engine);
    }

    public static function fromSeed(int $seed): self { return new self(new Mt19937($seed)); }
    public function float(): float { return $this->r->nextFloat(); }
    public function uniform(float $lo, float $hi): float { return $lo + ($hi - $lo) * $this->r->nextFloat(); }
    public function int(int $min, int $max): int { return $this->r->getInt($min, $max); }
    public function chance(float $p): bool { return $this->r->nextFloat() < $p; }
    public function pick(array $items): mixed { return $items[$this->r->getInt(0, count($items) - 1)]; }
    public function shuffle(array $items): array { return $this->r->shuffleArray($items); }

    public function state(): string { return serialize($this->engine); }
    public static function fromState(string $s): self
    {
        return new self(unserialize($s, ['allowed_classes' => [Mt19937::class]]));
    }
}
```

```php
interface TickPhase
{
    public function run(TickContext $ctx): void;
}

final class TickRunner
{
    /** @param list<TickPhase> $phases строго в порядке 02-vremya-i-tik.md */
    public function __construct(private readonly array $phases) {}

    public function tick(Game $game): void
    {
        $ctx = TickContext::begin($game);
        foreach ($this->phases as $phase) {
            $phase->run($ctx);
        }
        $game->clock()->next();
    }
}
```

```php
interface Intent {}

final readonly class MoveIntent implements Intent
{
    public function __construct(
        public Cell $next,
        public Activity $activity,
        public bool $pursuit = false,
        public ?int $watchingId = null,
    ) {}
}

final readonly class StayIntent implements Intent
{
    public function __construct(public Activity $activity, public bool $hide = false, public ?int $watchingId = null) {}
}

final readonly class AttackIntent implements Intent
{
    public function __construct(public int $targetId, public AttackMode $mode) {}
}

final readonly class DemandIntent implements Intent
{
    public function __construct(public int $targetId, public TollKind $kind) {}
}

final readonly class FleeIntent implements Intent
{
    public function __construct(public Cell $to) {}
}

enum AttackMode: string { case Plain = 'attack'; case Ambush = 'ambush'; case Storm = 'storm'; case Sortie = 'sortie'; }
enum TollKind: string { case Mzda = 'мзда'; case Duty = 'пошлина'; }
```

```php
interface DecisionRule
{
    /** null — правило не сработало, спросить следующее */
    public function decide(Band $band, TickContext $ctx): ?Intent;
}

final class Voevoda
{
    /** @param list<DecisionRule> $rules InTrouble, SelfHeal, NravReaction, FollowOrder, AfterOrder */
    public function __construct(private readonly array $rules) {}

    public function decide(Band $band, TickContext $ctx): Intent
    {
        foreach ($this->rules as $rule) {
            $intent = $rule->decide($band, $ctx);
            if ($intent !== null) {
                return $intent;
            }
        }
        return new StayIntent(Activity::Standing);
    }
}
```

```php
interface StepHandler
{
    public function intent(Band $band, OrderStep $step, TickContext $ctx): ?Intent;   // null — «не вышло»
    public function isDone(Band $band, OrderStep $step, TickContext $ctx): bool;
}

final class ShyGuard implements StepHandler     // обход обидчика для любого шага
{
    public function __construct(private readonly StepHandler $inner, private readonly Balance $balance) {}
    // isDone — как у inner; intent — null, если цель или первый шаг пути рядом с обидчиком
}
```

```php
interface NravBehaviour
{
    /** правило 3 воеводы: что делает нрав, видя чужих */
    public function onSight(Band $self, VisibleFoes $foes, TickContext $ctx): ?Intent;

    /** ответ на нападение или требование платы */
    public function respond(Band $self, Band $attacker): Response;   // enum: Fight, TryFlee, Nothing

    /** может ли засада бить эту цель */
    public function ambushes(Band $self, Band $passer): bool;
}

enum Nrav: string
{
    case Quiet = 'тихо';
    case Firm = 'твёрдо';
    case Bold = 'лихо';

    public function gait(): Gait
    {
        return $this === self::Quiet ? Gait::Stealth : Gait::Normal;
    }

    public function behaviour(Balance $b): NravBehaviour
    {
        return match ($this) {
            self::Quiet => new QuietNrav($b),
            self::Firm => new FirmNrav(),
            self::Bold => new BoldNrav($b),
        };
    }
}
```

```php
interface BotStyle
{
    public function name(): string;
    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order;
}
```

```php
interface GameEvent
{
    public function tick(): int;
    public function type(): EventType;
    /** @return array<string, scalar|array|null> для JSON и журнала */
    public function payload(): array;
}

final readonly class BattleFought implements GameEvent
{
    /** @param array<int, list<string>> $fallen id дружины → имена погибших */
    public function __construct(
        private int $tick,
        public int $attackerId,
        public int $defenderId,
        public int $winnerId,
        public float $chance,
        public AttackMode $mode,
        public int $gloryTaken,
        public array $fallen,
    ) {}
    // tick(), type(), payload()
}
```

```php
final readonly class Balance
{
    public function __construct(
        public int $mapSize = 26,
        public int $ticksPerDay = 144,
        public int $days = 14,
        public int $startPeople = 3,
        public float $startSilver = 45,
        public int $maxPeople = 8,
        public float $huntRate = 0.5,
        // … все числа из файлов 01–22, имена как в ТЗ, раздел 5
    ) {}

    /** @param array<string, int|float> $overrides для прогона баланса */
    public function with(array $overrides): self
    {
        return new self(...array_merge(get_object_vars($this), $overrides));
    }
}
```

Размер карты — параметр, а не константа. Тесты собирают мир 5 × 5.

## 5. Паттерны: где и зачем

| Паттерн | Где | Зачем именно здесь |
| --- | --- | --- |
| **Строитель** (Builder) | `WorldBuilder`, `WorldGenerator` как распорядитель | 12 шагов в строгом порядке, повтор при неудаче. Каждый шаг тестируется отдельно: «деревни при готовом рельефе», «дороги при готовых деревнях» |
| **Стратегия** (Strategy) | `StepHandler` (16 штук), `NravBehaviour` (3), `BotStyle` (8) | Одинаковый вызов, разное поведение. Новое действие — новый класс, `PlanFollower` не меняется |
| **Цепочка обязанностей** (Chain of Responsibility) | `Voevoda` и его `DecisionRule` | Пять правил по приоритету, первое сработавшее решает. Порядок — в одном списке, правило тестируется отдельно |
| **Команда** (Command) | намерения `*Intent`; исполняют фазы | Решения всех дружин собираются до исполнения. Намерение можно записать, проверить в тесте («при таком знании — такое намерение») и отложить до фазы встреч |
| **Конвейер** (Pipeline) | `TickRunner` и `TickPhase` | Порядок фаз — ядро правил. Фаза тестируется на готовом контексте |
| **Наблюдатель** (Observer) | `EventLog` → слушатели в приложении (PSR-14): летопись, статистика, запись в базу | Движок не знает, кто читает события. Летопись можно переписать, не трогая правил |
| **Хранитель** (Memento) | `SnapshotSerializer` | Сохранить сезон между тиками и восстановить, не открывая внутренности классов приложению |
| **Декоратор** (Decorator) | `ShyGuard` вокруг каждого `StepHandler` | Обход обидчика одинаков для всех шагов и не размазан по 16 классам |
| **Спецификация** (Specification) | `Spec/`: `Wounded`, `Rich`, `CanHireHere`, `CanAmbushAt`, `ActionAllowedAt` | Одни и те же условия нужны валидатору наказа, обработчикам и распорядку держателя. Сочетаются через `and()`, `not()` |
| **Объект-значение** (Value Object) | `Cell`, `OrderStep`, `Order`, `DangerEffect`, `Grudge`, `Transit`, все `*Intent` и события | Неизменяемые, сравниваются по значению — их можно смело хранить в памяти дружины и в снимке |
| **Реестр / фабрика** | `StepHandlers`, `BotStyles`, `Nrav::behaviour()` | Выбор реализации по ключу в одном месте |
| **Фасад** | `Game` для приложения; `BandView` для ботов | Приложение видит пять методов, а не 140 классов. Бот видит только своё знание |
| **Адаптер** (Adapter) | `SeededRandom` над `Random\Randomizer` | Движок зависит от своего интерфейса. В тестах — `ScriptedRandom` |
| **Строитель тестовых данных** | `tests/Support/Scenario` | Сценарий боя или засады собирается в 5 строк, а не в 50 |

### Где паттерн не нужен

- **Местность классами** (`Forest extends Cell`) — нет: `enum Terrain` с методами проще и быстрее.
- **Посетитель для событий** — нет: событие — типизированный класс, летопись разбирает его через `match ($event::class)` или словарь обработчиков.
- **Одиночка для баланса** — нет: `Balance` передаётся в конструкторы, тест подменяет числа.
- **Восстановление сезона из событий** (event sourcing) — нет: снимок проще. События — для летописи и разбора, не для состояния.
- **ORM для мира** — нет: мир живёт в снимке JSON, в таблицах — только то, что ищут и показывают (ТЗ, раздел 9).

## 6. Один тик по классам

| Фаза | Класс | Что делает | Правила |
| --- | --- | --- | --- |
| 0 | `MytDayPhase` | итог мыта за сутки | 17 |
| 1 | `EveningPhase` | `Upkeep`, `Respawn`, `Village::closeDay()`, наказы (игроки — `submitOrder`, боты — `BotStyle`) | 03, 04, 23 |
| 2 | `HintPhase` | слова стариков | 07 |
| 3 | `AnnouncePhase` | объявление о столице | 20 |
| 4 | `MovementPhase` | `Transit`, `Reveal`, `Dangers`, находка столицы; заполняет `ctx.arrived`, `ctx.wasHidden` | 06, 07, 12, 20 |
| 5 | `VisibilityPhase` | `Visibility`; события `Met` | 07 |
| 6 | `DecisionPhase` | `Voevoda::decide()` каждой → `ctx.intents` | 05, 04, 13 |
| 7 | `EncounterPhase` | перемешать, засады вперёд; `Encounter` → `NravBehaviour::respond`, `TollCollector`, `BattleResolver`, `Loot`, `Retreat`, `Ownership`; `ctx.engaged` | 14–18, 21 |
| 8 | `PeacefulPhase` | исполняет `MoveIntent`, `FleeIntent`, `StayIntent` по занятию: `Hunting`, `Market`, `Hiring`, `Healing`, `Asking`, `MytCollector`, `Walls` | 06, 08–11, 16, 17, 20 |
| 9 | `CapitalPhase` | `Siege::update`, `RoadPosts::update` (посты и блокада — один список постов и для дани, и для блокады), лагерь и заживление, `Ownership::occupyEmpty`, `CapitalIncome`, голод, холод, поджог стены | 11, 20, 21 |

```mermaid
classDiagram
    class Game {
        +advanceTo(tick)
        +submitOrder(bandId, order)
        +result()
    }
    class TickRunner {
        +tick(game)
    }
    class TickPhase {
        <<interface>>
        +run(ctx)
    }
    class TickContext {
        arrived
        wasHidden
        intents
        engaged
    }
    class Voevoda {
        +decide(band, ctx) Intent
    }
    class DecisionRule {
        <<interface>>
        +decide(band, ctx) Intent
    }
    class FollowOrder
    class PlanFollower {
        +next(band, ctx) Intent
    }
    class StepHandler {
        <<interface>>
        +intent(band, step, ctx)
        +isDone(band, step, ctx)
    }
    class ShyGuard
    class NravBehaviour {
        <<interface>>
        +onSight()
        +respond()
        +ambushes()
    }
    class Intent {
        <<interface>>
    }
    class BattleResolver {
        +fight(a, d, mode)
    }
    class EventLog {
        +record(event)
        +drain()
    }
    class RandomSource {
        <<interface>>
    }

    Game --> World
    Game --> Band
    Game --> EventLog
    Game --> RandomSource
    Band --> Knowledge
    TickRunner --> TickPhase
    TickPhase <|.. DecisionPhase
    TickPhase <|.. EncounterPhase
    TickPhase <|.. PeacefulPhase
    TickPhase ..> TickContext
    DecisionPhase --> Voevoda
    Voevoda --> DecisionRule
    DecisionRule <|.. FollowOrder
    DecisionRule <|.. NravReaction
    FollowOrder --> PlanFollower
    NravReaction --> NravBehaviour
    PlanFollower --> StepHandler
    StepHandler <|.. ShyGuard
    ShyGuard --> StepHandler : оборачивает
    Voevoda ..> Intent : выдаёт
    EncounterPhase ..> Intent : исполняет
    PeacefulPhase ..> Intent : исполняет
    EncounterPhase --> BattleResolver
```

## 7. Что входит в снимок

Всё, без чего следующий тик пойдёт иначе:

- `tick`, состояние генератора случая (`SeededRandom::state()`), версия формата;
- мир: остатки в лесах; по деревням — продано сегодня и вчера, нанято сегодня; столица — держатель, стены, кто нашёл и когда, счётчик осады, флаг осады, флаг блокады, тик объявления. Рельеф, деревни, дороги и опасности тоже кладутся в снимок — так снимок не зависит от версии генератора;
- по каждой дружине — все поля таблицы `Band` из раздела 3, с `Knowledge`, `Memory`, `PlanCursor` (включая состояния шагов), накопителями `GloryLedger`, счётчиком мыта за сутки и ключами «событие уже писали» (`no_hire` за день, `shy_skip` на обидчика и шаг, `meet` на пару);
- журнал событий в снимок не входит: он в таблице `game_event`.

Тест: снимок → восстановление → снимок дают одинаковый JSON. Ещё тест: сезон, прерванный снимком на каждом 50-м тике, кончается тем же журналом, что и без перерывов.

## 8. Тесты

| Уровень | Как | Пример |
| --- | --- | --- |
| Правило | `Scenario` + `ScriptedRandom`, один вызов правила | `BattleResolver`: силы 3,0 и 2,0, случай 0,8 → победил A ([15-boy.md](15-boy.md)) |
| Обработчик шага | знание дружины + шаг → ожидаемое намерение | `SellAndHireHandler` в селе, где наняли 3 → `null` и `NoHire` |
| Фаза | готовый `TickContext` → состояние после | `EncounterPhase`: засада и нападение в одном тике — засада первая |
| Тик целиком | `Scenario` на 5 × 5, 20 тиков | дружина идёт в лес, промышляет, мешки полны к нужному тику |
| Сезон | зерно → хеш журнала | одинаков при двух запусках и при прерывании снимками |
| Баланс | `game:simulate --seasons=300` | цифры в допусках ТЗ, раздел 12.2 |

Каждый пример «Проверки для тестов» из файлов 01–23 — готовый тест.

## 9. Порядок реализации (связь с планом)

| Шаг плана | Что пишем | Файлы правил |
| --- | --- | --- |
| 2. Мир | `Geometry`, `Terrain`, `World/*`, `WorldBuilder`, `RandomSource`, `Balance`, `Clock` | 01, 02 |
| 3. Дружина | `Band`, `Person`, `Knowledge`, `Reveal`, `Visibility`, `Pathfinder`, `RiskMap`, `MoveTime`, `Hunting`, `Market`, `Hiring`, `Healing`, `Dangers`, `Upkeep`, `Wipe`, `Respawn` | 03, 06–12 |
| 4. Наказ и тик | `Order/*`, `Spec/*`, обработчики шагов, `PlanFollower`, `Voevoda`, намерения, фазы, `TickRunner`, нравы, встречи, бой, засада, застава, столица, осада, слава | 04, 05, 13–22 |
| 5. Боты | `BandView`, `PublicInfo`, `BotKit`, 8 стилей, `game:simulate` | 23 |
| 6. Хранение | `SnapshotSerializer`, таблицы, очереди | ТЗ, раздел 9 |
| 7. Летопись | слушатели событий, `ReportBuilder` | ТЗ, раздел 7 |

## 10. Приложение (Symfony) — коротко

| Часть | Классы | Паттерн |
| --- | --- | --- |
| Входящие из Telegram | `UpdateRouter` → `CommandHandler` (/start, /join…), `CallbackHandler`, `OrderTextHandler`, `FallbackHandler` | цепочка обязанностей |
| Диалог наказа | `OrderDialog`, состояния `MenuState`, `StepState`, `PlaceState`, `SideState`, `BandState`, `ActionState`, `CountState`, `DeadlineState`, `NravState`, `ReviewState`, `ConfirmedState` | состояние (State), ТЗ 6.4 |
| Отправка | `TelegramSender` ← `RateLimitedSender` ← `RetryingSender` ← `LoggingSender` ← `BotApiClient` | декоратор; адаптер над HttpClient |
| Донесения | `ReportBuilder` (заголовок, рассказ, люди, обстановка, наказ) → `MorningReport`, `NoonReport`, `EveningReport`; `ChannelEdition`; `EventNarrator` на тип события; `PhraseBook`, `JokePicker` | шаблонный метод, стратегия |
| Сезон | `GameService` (загрузить снимок, `advanceTo`, сохранить, разослать события), `AdvanceGameHandler`, `PublishReportsHandler` | — |
| Хранение | `GameRepository` (снимок с оптимистичной блокировкой), `BandRepository`, `EventRepository`, `ReportRepository`, `OutboxRepository` | репозиторий, единица работы (Doctrine) |
| API | контроллеры, DTO, `ProblemDetailsListener` | — |
