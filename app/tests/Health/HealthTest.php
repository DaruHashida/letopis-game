<?php

declare(strict_types=1);

namespace App\Tests\Health;

use App\Health\HealthCheck;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthTest extends WebTestCase
{
    #[TestDox('Службы не отвечают — 503 и видно, какие')]
    public function testServicesDown(): void
    {
        $client = self::createClient();
        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(503);
        self::assertJsonStringEqualsJsonString(
            '{"status": "fail", "services": {"postgres": false, "redis": false, "rabbitmq": false}}',
            (string) $client->getResponse()->getContent(),
        );
    }

    public function testServiceUp(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);
        $address = stream_socket_get_name($server, false);

        $client = self::createClient();
        self::getContainer()->set(HealthCheck::class, new HealthCheck(['redis' => "redis://$address"]));
        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"status":"ok"', (string) $client->getResponse()->getContent());
        fclose($server);
    }

    public function testBrokenDsnIsNotHealthy(): void
    {
        self::assertSame(['a' => false, 'b' => false], (new HealthCheck(['a' => '', 'b' => 'mystery://host']))->run());
    }
}
