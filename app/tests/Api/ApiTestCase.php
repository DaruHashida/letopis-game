<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Общее для тестов API: чистые таблицы, сброшенные лимиты и кеш, запросы с токеном и без. */
abstract class ApiTestCase extends WebTestCase
{
    protected const TOKEN = 'test-admin';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em()->getConnection()->executeStatement('TRUNCATE game, player, simulation RESTART IDENTITY CASCADE');
        foreach (['cache.limits', 'cache.api'] as $pool) {
            $cache = self::getContainer()->get($pool);
            self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
            $cache->clear();
        }
    }

    /**
     * @param array<string, mixed>|string|null $body    строка — тело как есть
     * @param array<string, string>            $headers
     *
     * @return array<string, mixed> разобранный ответ; пустой — у ответа без тела
     */
    protected function call(string $method, string $uri, array|string|null $body = null, ?string $token = null, array $headers = []): array
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $this->client->request($method, $uri, server: $server, content: \is_array($body) ? json_encode($body, \JSON_THROW_ON_ERROR) : $body);
        $content = (string) $this->client->getResponse()->getContent();
        $data = '' === $content ? [] : json_decode($content, true, flags: \JSON_THROW_ON_ERROR);

        return \is_array($data) ? $data : [];
    }

    /** @phpstan-impure */
    protected function code(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    /** @phpstan-impure */
    protected function header(string $name): ?string
    {
        return $this->client->getResponse()->headers->get($name);
    }

    protected function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        return $em instanceof EntityManagerInterface ? $em : throw new \LogicException('Нет EntityManager.');
    }
}
