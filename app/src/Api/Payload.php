<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Constraints\Collection;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Тело запроса: JSON-объект, проверенный правилами Symfony Validator; иначе — 400 или 422. */
final readonly class Payload
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    /** @return array<string, mixed> */
    public function read(Request $request, Collection $rules): array
    {
        try {
            $data = json_decode('' === $request->getContent() ? '{}' : $request->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw ApiProblem::badJson($e->getMessage());
        }
        if (!\is_array($data) || array_is_list($data) && [] !== $data) {
            throw ApiProblem::badJson('Ждём JSON-объект.');
        }
        $violations = [];
        foreach ($this->validator->validate($data, $rules) as $violation) {
            $violations[] = ['field' => trim(str_replace('][', '.', $violation->getPropertyPath()), '[]'), 'message' => (string) $violation->getMessage()];
        }
        if ([] !== $violations) {
            throw ApiProblem::invalid($violations);
        }

        return $data;
    }
}
