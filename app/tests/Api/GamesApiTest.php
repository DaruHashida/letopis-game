<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Season;
use App\Season\GameService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('integration')]
final class GamesApiTest extends ApiTestCase
{
    private const SEED = 46;
    private const START = '2027-01-05 21:00:00+03:00';

    #[TestDox('Создать и запустить сезон может только админ; запуск второй раз — 409')]
    public function testCreateAndStart(): void
    {
        $this->call('POST', '/api/v1/games', ['seed' => self::SEED]);
        self::assertSame([401, 'Bearer'], [$this->code(), $this->header('WWW-Authenticate')]);
        $this->call('POST', '/api/v1/games', ['seed' => self::SEED], 'чужой');
        self::assertSame(403, $this->code());

        $created = $this->call('POST', '/api/v1/games', ['seed' => self::SEED, 'speed' => 6, 'channel' => -100], self::TOKEN);
        self::assertSame([201, '/api/v1/games/1'], [$this->code(), $this->header('Location')]);
        self::assertSame(['recruiting', 6, []], [$created['status'], $created['speed'], $created['bands']]);

        $started = $this->call('POST', '/api/v1/games/1/start', token: self::TOKEN);
        self::assertSame([202, 'running', 8], [$this->code(), $started['status'], \count((array) $started['bands'])]);

        $again = $this->call('POST', '/api/v1/games/1/start', token: self::TOKEN);
        self::assertSame([409, 'application/problem+json', '/errors/conflict'], [$this->code(), $this->header('Content-Type'), $again['type']]);
    }

    #[TestDox('Ошибки — в формате RFC 9457: испорченный JSON — 400, неверные данные — 422 со списком полей, нет сезона — 404')]
    public function testProblems(): void
    {
        $this->call('POST', '/api/v1/games', '{"seed":', self::TOKEN);
        self::assertSame(400, $this->code());

        $invalid = $this->call('POST', '/api/v1/games', ['seed' => -1, 'speed' => 601, 'lishnee' => 1], self::TOKEN);
        self::assertSame(422, $this->code());
        self::assertSame(['lishnee', 'seed', 'speed'], self::fields($invalid));
        self::assertStringStartsWith('seed: ', (string) $invalid['detail']);

        $missing = $this->call('GET', '/api/v1/games/99');
        self::assertSame([404, 'Нет сезона 99.'], [$this->code(), $missing['detail']]);

        $this->call('GET', '/api/v1/games?limit=51');
        self::assertSame(422, $this->code());
    }

    #[TestDox('Список сезонов: фильтр по статусу, постранично, новые первыми')]
    public function testList(): void
    {
        $games = $this->games();
        $games->open(1, 600);
        $games->open(2, 600);
        $games->create(3, 600, new \DateTimeImmutable(self::START));

        $recruiting = $this->call('GET', '/api/v1/games?status=recruiting&limit=1&page=2');

        self::assertSame([200, 2, 1], [$this->code(), $recruiting['total'], \count((array) $recruiting['items'])]);
        self::assertSame(1, $recruiting['items'][0]['id'] ?? null);
    }

    #[TestDox('Пока сезон идёт: карта закрыта всем, кроме админа, журнал — только события из уже вышедших выпусков')]
    public function testRunningSeason(): void
    {
        $season = $this->games()->create(self::SEED, 1, new \DateTimeImmutable(self::START));
        $this->games()->advance($season->id(), new \DateTimeImmutable(self::START.' +300 seconds'));

        $this->call('GET', '/api/v1/games/1/map');
        self::assertSame(403, $this->code());
        $this->call('GET', '/api/v1/games/1/replay');
        self::assertSame(403, $this->code());
        $map = $this->call('GET', '/api/v1/games/1/map', token: self::TOKEN);
        self::assertSame([200, 26], [$this->code(), $map['size']]);

        // Тик 300 — день 3, 23:00; последний выпуск — в 20:00, тик 282.
        $events = $this->call('GET', '/api/v1/games/1/events')['events'];
        self::assertIsArray($events);
        self::assertNotSame([], $events);
        foreach ($events as $event) {
            self::assertLessThan(282, $event['tick']);
            self::assertNotContains($event['type'], ['step', 'hunt', 'sell', 'meet']);
        }
    }

    #[TestDox('Конец сезона: состояние с ETag по тику, журнал с фильтрами, карта и реплей открыты всем')]
    public function testFinishedSeason(): void
    {
        $season = $this->games()->create(self::SEED, 1, new \DateTimeImmutable(self::START));
        $this->games()->advance($season->id(), new \DateTimeImmutable(self::START.' +1 day'));
        $this->em()->clear();
        self::assertSame(2016, $this->em()->find(Season::class, 1)?->tick());

        $state = $this->call('GET', '/api/v1/games/1');
        self::assertSame(['finished', 14, 2016], [$state['status'], $state['day'], $state['tick']]);
        self::assertGreaterThan(0, array_sum(array_column((array) $state['bands'], 'glory')));
        $etag = (string) $this->header('ETag');
        $this->call('GET', '/api/v1/games/1', headers: ['If-None-Match' => $etag]);
        self::assertSame(304, $this->code());

        $battles = $this->call('GET', '/api/v1/games/1/events?type=battle&since=1000')['events'];
        self::assertIsArray($battles);
        foreach ($battles as $event) {
            self::assertSame('battle', $event['type']);
            self::assertGreaterThanOrEqual(1000, $event['tick']);
        }
        $own = $this->call('GET', '/api/v1/games/1/events?band=3&limit=5')['events'];
        self::assertSame([3, 3, 3, 3, 3], array_column((array) $own, 'band'));

        $replay = $this->call('GET', '/api/v1/games/1/replay');
        self::assertSame(200, $this->code());
        self::assertCount(2016, (array) $replay['frames']);
        self::assertSame([0, 8], [$replay['frames'][0][0] ?? null, \count((array) ($replay['frames'][0][1] ?? []))]);
        self::assertCount(26, (array) ($replay['map']['cells'] ?? []));
        self::assertCount(8, (array) $replay['known']);
        // Сутки начинаются в 21:00: первый выпуск — утро второго дня.
        self::assertStringStartsWith('Утро второго дня', (string) ($replay['channel'][0]['text'] ?? ''));
        self::assertCount(8, (array) $replay['reports']);
    }

    #[TestDox('Чтение — не больше 60 запросов в минуту с одного адреса; дальше — 429 с Retry-After')]
    public function testReadLimit(): void
    {
        for ($i = 0; $i < 60; ++$i) {
            $this->call('GET', '/api/v1/games');
        }
        self::assertSame(200, $this->code());

        $this->call('GET', '/api/v1/games');
        self::assertSame(429, $this->code());
        self::assertGreaterThan(0, (int) $this->header('Retry-After'));
    }

    #[TestDox('Описание API — OpenAPI 3.1 на /api/doc.json, Swagger UI на /api/doc; страница сезона отдаётся')]
    public function testDocAndPage(): void
    {
        $doc = $this->call('GET', '/api/doc.json');
        self::assertSame('3.1.0', $doc['openapi']);
        self::assertArrayHasKey('/api/v1/games/{id}/replay', (array) $doc['paths']);

        $this->client->request('GET', '/api/doc');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/seasons/7');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/api/v1/games/${ID}/replay', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed> $problem
     *
     * @return list<string>
     */
    private static function fields(array $problem): array
    {
        $fields = array_column((array) $problem['violations'], 'field');
        sort($fields);

        return array_map(strval(...), $fields);
    }

    private function games(): GameService
    {
        $games = self::getContainer()->get(GameService::class);

        return $games instanceof GameService ? $games : throw new \LogicException('Нет GameService.');
    }
}
