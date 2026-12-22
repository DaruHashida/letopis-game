<?php

declare(strict_types=1);

namespace App\Season;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/** Страница сезона: карта и летопись. Данные она берёт из REST API, сама страница — только разметка и скрипт. */
#[AsController]
final readonly class SeasonPageController
{
    public function __construct(private Environment $twig)
    {
    }

    #[Route('/seasons/{id<\d+>}', name: 'season_page', methods: ['GET'])]
    public function __invoke(int $id): Response
    {
        return new Response($this->twig->render('season.html.twig', ['id' => $id]));
    }
}
