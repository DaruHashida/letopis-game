<?php

declare(strict_types=1);

namespace App\Health;

/**
 * Отвечают ли порты служб, без которых игра не идёт.
 */
final readonly class HealthCheck
{
    private const TIMEOUT_SECONDS = 1.0;
    private const DEFAULT_PORTS = ['postgresql' => 5432, 'redis' => 6379, 'amqp' => 5672];

    /** @param array<string, string> $services имя службы → DSN */
    public function __construct(
        #[\SensitiveParameter]
        private array $services,
    ) {
    }

    /** @return array<string, bool> имя службы → отвечает ли */
    public function run(): array
    {
        return array_map($this->answers(...), $this->services);
    }

    private function answers(string $dsn): bool
    {
        $parts = parse_url($dsn);
        $port = $parts['port'] ?? self::DEFAULT_PORTS[$parts['scheme'] ?? ''] ?? null;
        if (!isset($parts['host']) || null === $port) {
            return false;
        }
        $connection = @stream_socket_client("tcp://{$parts['host']}:$port", $code, $message, self::TIMEOUT_SECONDS);
        if (false === $connection) {
            return false;
        }
        fclose($connection);

        return true;
    }
}
