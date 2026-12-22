<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Ошибка API в формате RFC 9457 (application/problem+json): её ловит ProblemListener и отдаёт клиенту как есть.
 */
final class ApiProblem extends \RuntimeException
{
    /**
     * @param list<array{field: string, message: string}> $violations
     */
    private function __construct(
        public readonly int $status,
        public readonly string $slug,
        public readonly string $title,
        public readonly string $detail = '',
        public readonly array $violations = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct('' === $detail ? $title : $detail);
    }

    public static function badJson(string $detail): self
    {
        return new self(400, 'bad-json', 'Испорченный JSON', $detail);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'unauthorized', 'Нужен токен администратора', 'Заголовок Authorization: Bearer <ADMIN_TOKEN>.');
    }

    public static function forbidden(string $detail): self
    {
        return new self(403, 'forbidden', 'Нет прав', $detail);
    }

    public static function notFound(string $detail): self
    {
        return new self(404, 'not-found', 'Не найдено', $detail);
    }

    public static function conflict(string $detail): self
    {
        return new self(409, 'conflict', 'Нельзя в нынешнем состоянии', $detail);
    }

    /** @param list<array{field: string, message: string}> $violations */
    public static function invalid(array $violations): self
    {
        $detail = implode('; ', array_map(static fn (array $v): string => "{$v['field']}: {$v['message']}", $violations));

        return new self(422, 'validation', 'Неверные данные', $detail, $violations);
    }

    public static function tooMany(int $retryAfter): self
    {
        return new self(429, 'rate-limit', 'Слишком много запросов', "Повторите через {$retryAfter} с.", retryAfter: $retryAfter);
    }

    /** @return array<string, mixed> тело ответа */
    public function body(): array
    {
        return array_filter([
            'type' => '/errors/'.$this->slug,
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
            'violations' => $this->violations,
        ], static fn (mixed $value): bool => '' !== $value && [] !== $value);
    }
}
