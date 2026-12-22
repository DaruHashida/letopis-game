<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/** Закрытая часть API: заголовок Authorization: Bearer <ADMIN_TOKEN>. Пустой токен в окружении закрывает её совсем. */
final readonly class AdminToken
{
    public function __construct(#[Autowire('%env(ADMIN_TOKEN)%')] private string $token)
    {
    }

    public function isAdmin(Request $request): bool
    {
        $given = self::bearer($request);

        return '' !== $this->token && null !== $given && hash_equals($this->token, $given);
    }

    public function require(Request $request): void
    {
        if (null === self::bearer($request)) {
            throw ApiProblem::unauthorized();
        }
        if (!$this->isAdmin($request)) {
            throw ApiProblem::forbidden('Токен не подходит.');
        }
    }

    public static function bearer(Request $request): ?string
    {
        $header = (string) $request->headers->get('Authorization', '');

        return str_starts_with($header, 'Bearer ') ? substr($header, 7) : null;
    }
}
