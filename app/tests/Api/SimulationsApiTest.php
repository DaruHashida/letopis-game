<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Simulation\RunSimulation;
use App\Simulation\RunSimulationHandler;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('integration')]
final class SimulationsApiTest extends ApiTestCase
{
    #[TestDox('Заявка на прогон — 202 и номер; воркер прогоняет, по номеру — итоги: победы по стилям, столица, бои, выбывшие')]
    public function testQueuedAndDone(): void
    {
        $queued = $this->call('POST', '/api/v1/simulations', ['seasons' => 2, 'seed' => 46, 'overrides' => ['HUNT_RATE' => 0.6]], self::TOKEN);
        self::assertSame([202, 'queued'], [$this->code(), $queued['status']]);
        $location = (string) $this->header('Location');
        self::assertSame("/api/v1/simulations/{$queued['id']}", $location);

        $sent = $this->transport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(RunSimulation::class, $message);
        $handler = self::getContainer()->get(RunSimulationHandler::class);
        self::assertInstanceOf(RunSimulationHandler::class, $handler);
        $handler($message);

        $done = $this->call('GET', $location);
        // Порядок ключей jsonb свой — сравниваем без него.
        self::assertEquals(['done', ['seasons' => 2, 'seed' => 46, 'roster' => null, 'overrides' => ['HUNT_RATE' => 0.6]]], [$done['status'], $done['params']]);
        $result = (array) $done['result'];
        self::assertEqualsWithDelta(100.0, array_sum((array) $result['wins']), 0.11);
        self::assertSame(2, $result['seasons']);
        self::assertArrayHasKey('capital_found', $result);
        self::assertArrayHasKey('battles', $result);
        self::assertArrayHasKey('out', $result);
    }

    #[TestDox('Проверка заявки: число сезонов, стили по числу дружин, только известные числа баланса и нужного типа')]
    public function testValidation(): void
    {
        $problem = $this->call('POST', '/api/v1/simulations', ['seasons' => 1001, 'roster' => ['повар']], self::TOKEN);
        self::assertSame(422, $this->code());
        self::assertSame(['roster.0', 'seasons'], self::fields($problem));

        $this->call('POST', '/api/v1/simulations', ['seasons' => 1, 'roster' => ['хозяйственник']], self::TOKEN);
        self::assertSame(422, $this->code());

        $overrides = $this->call('POST', '/api/v1/simulations', ['seasons' => 1, 'overrides' => ['NO_SUCH' => 1, 'BAND_COUNT' => 8.5, 'HUNT_RATE' => 'много']], self::TOKEN);
        self::assertSame(['overrides.BAND_COUNT', 'overrides.HUNT_RATE', 'overrides.NO_SUCH'], self::fields($overrides));
        self::assertSame([], $this->transport()->getSent());
    }

    #[TestDox('Больше двух прогонов сразу — 409; нет прогона — 404')]
    public function testLimits(): void
    {
        $this->call('POST', '/api/v1/simulations', ['seasons' => 1], self::TOKEN);
        $this->call('POST', '/api/v1/simulations', ['seasons' => 1], self::TOKEN);
        $this->call('POST', '/api/v1/simulations', ['seasons' => 1], self::TOKEN);
        self::assertSame(409, $this->code());

        $this->call('GET', '/api/v1/simulations/00000000-0000-4000-8000-000000000000');
        self::assertSame(404, $this->code());
        $this->call('GET', '/api/v1/simulations/не-номер');
        self::assertSame(404, $this->code());
    }

    #[TestDox('Изменение — не больше 10 запросов в минуту на токен')]
    public function testWriteLimit(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->call('POST', '/api/v1/games', ['seed' => $i], self::TOKEN);
        }
        self::assertSame(201, $this->code());

        $this->call('POST', '/api/v1/games', ['seed' => 10], self::TOKEN);
        self::assertSame(429, $this->code());
    }

    /**
     * @param array<string, mixed> $problem
     *
     * @return list<string>
     */
    private static function fields(array $problem): array
    {
        $fields = array_map(strval(...), array_column((array) $problem['violations'], 'field'));
        sort($fields);

        return $fields;
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.simulations');

        return $transport instanceof InMemoryTransport ? $transport : throw new \LogicException('Нет транспорта simulations.');
    }
}
