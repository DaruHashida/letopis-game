<?php

declare(strict_types=1);

namespace App\Api;

use App\Chronicle\Chronicle;
use App\Entity\Band;
use App\Entity\GameState;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Engine\Game;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Poka\Engine\World\Route;
use Poka\Engine\World\Village;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Что API отдаёт о сезоне: состояние, журнал, карту и реплей. Ответы живут в Redis до следующего тика,
 * карта — пока жив сезон: после старта она не меняется.
 */
final readonly class SeasonView
{
    /** Что канал рассказывает о событиях (ChannelEdition): во время сезона журнал открыт только по ним. */
    private const PUBLIC_TYPES = ['announce', 'capital_taken', 'battle', 'wiped', 'out', 'walls', 'left_city', 'starved', 'respawn', 'hint', 'walls_burned', 'tyn', 'blockade', 'danger'];
    private const TICKS_PER_DAY = 144;
    private const DAY = 86400;

    public function __construct(
        private EntityManagerInterface $em,
        private Connection $db,
        #[Autowire(service: 'cache.api')] private CacheInterface $cache,
    ) {
    }

    public function season(int $id): Season
    {
        return $this->em->find(Season::class, $id) ?? throw ApiProblem::notFound("Нет сезона {$id}.");
    }

    /** @return array<string, mixed> сезон: день, тик, статус, дружины, держатель столицы */
    public function state(Season $season): array
    {
        return $this->cache->get(self::key($season, 'state'), function () use ($season): array {
            $game = $this->game($season);
            $bands = [];
            foreach ($this->bands($season) as $band) {
                // В наборе мест ещё нет: дружины — записавшиеся люди.
                $number = null === $game ? null : $band->number();
                $engine = null === $number ? null : $game->band($number);
                $bands[] = [
                    'number' => $number,
                    'name' => $band->princeName(),
                    'player' => null !== $band->player(),
                    'style' => $band->botStyle(),
                    'glory' => null === $engine ? 0 : (int) round($engine->glory()->total()),
                    'out' => $engine?->isOut() ?? false,
                ];
            }
            $holder = $game?->world()->capital()->holderId();

            return [
                'id' => $season->id(),
                'status' => $season->status()->value,
                'seed' => $season->seed(),
                'speed' => $season->secondsPerTick(),
                'day' => min(intdiv($season->tick(), self::TICKS_PER_DAY) + 1, $game?->balance()->days ?? 1),
                'tick' => $season->tick(),
                'holder' => $holder,
                'bands' => $bands,
            ];
        });
    }

    /**
     * Журнал событий. Пока сезон идёт — только то, что уже было в канале: события, о которых говорит выпуск, до последнего выпуска.
     *
     * @return list<array{tick: int, type: string, band: ?int, data: mixed}>
     */
    public function events(Season $season, ?int $since, ?string $type, ?int $band, int $limit): array
    {
        $key = self::key($season, 'events.'.md5(serialize([$since, $type, $band, $limit])));

        return $this->cache->get($key, function () use ($season, $since, $type, $band, $limit): array {
            $sql = 'SELECT tick, type, band_number, data FROM game_event WHERE game_id = :game';
            $params = ['game' => $season->id()];
            $types = [];
            if (null !== $since) {
                $sql .= ' AND tick >= :since';
                $params['since'] = $since;
            }
            if (null !== $type) {
                $sql .= ' AND type = :type';
                $params['type'] = $type;
            }
            if (null !== $band) {
                $sql .= ' AND band_number = :band';
                $params['band'] = $band;
            }
            if (SeasonStatus::Finished !== $season->status()) {
                // Объявление о столице назначено ровно на час выпуска — оно уже в выпуске.
                $sql .= " AND type IN (:public) AND (tick < :release OR (tick = :release AND type = 'announce'))";
                $params['public'] = self::PUBLIC_TYPES;
                $params['release'] = Chronicle::previousRelease($season->tick() + 1);
                $types['public'] = ArrayParameterType::STRING;
            }
            $sql .= ' ORDER BY id LIMIT '.$limit;

            return array_map(static fn (array $row): array => [
                'tick' => (int) $row['tick'],
                'type' => (string) $row['type'],
                'band' => null === $row['band_number'] ? null : (int) $row['band_number'],
                'data' => json_decode((string) $row['data'], true, flags: \JSON_THROW_ON_ERROR),
            ], $this->db->fetchAllAssociative($sql, $params, $types));
        });
    }

    /** @return array<string, mixed> карта: местность по строкам, деревни, дороги, опасности, столица */
    public function map(Season $season): array
    {
        return $this->cache->get("game.{$season->id()}.map", function (ItemInterface $item) use ($season): array {
            $item->expiresAfter(self::DAY);
            $world = ($this->game($season) ?? throw ApiProblem::conflict('Сезон ещё в наборе: мира нет.'))->world();
            $rows = [];
            for ($y = 0; $y < $world->size(); ++$y) {
                $row = '';
                for ($x = 0; $x < $world->size(); ++$x) {
                    $row .= $world->terrain(new Cell($x, $y))->value;
                }
                $rows[] = $row;
            }
            $dangers = [];
            foreach ($world->dangers() as $key => $kind) {
                $dangers[] = ['pos' => self::pos(Cell::fromKey($key)), 'kind' => $kind->value];
            }

            return [
                'size' => $world->size(),
                'cells' => $rows,
                'villages' => array_map(static fn (Village $v): array => ['name' => $v->name(), 'pos' => self::pos($v->cell()), 'market' => $v->isMarket()], $world->villages()),
                'roads' => array_map(static fn (Route $route): array => array_map(self::pos(...), [$route->from, ...$route->cells]), $world->roads()->routes()),
                'dangers' => $dangers,
                'capital' => self::pos($world->capital()->cell()),
            ];
        });
    }

    /**
     * Всё для страницы сезона одним ответом: карта, дружины, где была каждая дружина в каждый тик
     * (x, y, людей, держит ли столицу, чем занята), когда какую клетку узнала, о каких бедах знает к концу,
     * выпуски канала и донесения.
     *
     * @return array<string, mixed>
     */
    public function replay(Season $season): array
    {
        return $this->cache->get(self::key($season, 'replay'), function () use ($season): array {
            $game = $this->game($season) ?? throw ApiProblem::conflict('Сезон ещё в наборе: мира нет.');
            $capital = $game->world()->capital();
            $frames = [];
            foreach ($this->db->iterateAssociative('SELECT tick, band_number, x, y, names, holds, activity FROM band_trace WHERE game_id = ? ORDER BY tick, band_number', [$season->id()]) as $row) {
                $people = json_decode((string) $row['names'], true, flags: \JSON_THROW_ON_ERROR);
                $frames[(int) $row['tick']][(int) $row['band_number']] = [(int) $row['x'], (int) $row['y'], \is_array($people) ? \count($people) : 0, (bool) $row['holds'], (string) $row['activity']];
            }
            $known = $dangers = [];
            foreach ($game->bands() as $band) {
                foreach ($band->knowledge()->learned() as $key => $tick) {
                    $cell = Cell::fromKey($key);
                    $known[$band->id()][] = [$cell->x, $cell->y, $tick];
                }
                $dangers[$band->id()] = array_map(static fn (int $key): array => self::pos(Cell::fromKey($key)), array_keys($band->knowledge()->dangers()));
            }
            $channel = $reports = [];
            foreach ($this->db->iterateAssociative('SELECT r.tick, r.text, b.number FROM report r LEFT JOIN band b ON b.id = r.band_id WHERE r.game_id = ? ORDER BY r.id', [$season->id()]) as $row) {
                $entry = ['tick' => (int) $row['tick'], 'text' => (string) $row['text']];
                if (null === $row['number']) {
                    $channel[] = $entry;
                } else {
                    $reports[(int) $row['number']][] = $entry;
                }
            }

            return [
                ...$this->state($season),
                'map' => $this->map($season),
                'ticks_per_day' => $game->balance()->ticksPerDay,
                'capital_found' => $capital->foundAt(),
                'capital_announced' => $capital->announceAt(),
                'frames' => array_map(static fn (int $tick, array $bands): array => [$tick, array_values($bands)], array_keys($frames), array_values($frames)),
                'known' => $known,
                'known_dangers' => $dangers,
                'channel' => $channel,
                'reports' => $reports,
            ];
        });
    }

    public function etag(Season $season): string
    {
        return "{$season->id()}-{$season->tick()}-{$season->status()->value}";
    }

    private function game(Season $season): ?Game
    {
        $state = $this->em->find(GameState::class, $season->id());

        return null === $state ? null : (new SnapshotSerializer())->fromJson($state->state());
    }

    /** @return list<Band> */
    private function bands(Season $season): array
    {
        return $this->em->getRepository(Band::class)->findBy(['season' => $season], ['number' => 'ASC', 'id' => 'ASC']);
    }

    private static function key(Season $season, string $what): string
    {
        return "game.{$season->id()}.{$season->tick()}.{$season->status()->value}.{$what}";
    }

    /** @return array{int, int} */
    private static function pos(Cell $cell): array
    {
        return [$cell->x, $cell->y];
    }
}
