<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Season;
use App\Entity\SeasonStatus;
use App\Season\GameService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

/** Сезоны (ТЗ 8.1): список, создание и запуск — админу, состояние, журнал, карта и реплей. */
#[AsController]
#[OA\Tag(name: 'Сезоны')]
final readonly class GamesController
{
    private const MAX_PAGE = 50;
    private const MAX_EVENTS = 1000;

    public function __construct(
        private EntityManagerInterface $em,
        private GameService $games,
        private SeasonView $view,
        private AdminToken $admin,
        private Payload $payload,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api/v1/games', name: 'api_games', methods: ['GET'])]
    #[OA\Get(summary: 'Список сезонов', parameters: [
        new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['recruiting', 'running', 'finished'])),
        new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
        new OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 20)),
    ])]
    #[OA\Response(response: 200, description: 'Сезоны, новые первыми')]
    public function list(Request $request): JsonResponse
    {
        $status = $request->query->get('status');
        if (null !== $status && null === SeasonStatus::tryFrom((string) $status)) {
            throw ApiProblem::invalid([['field' => 'status', 'message' => 'recruiting, running или finished']]);
        }
        $page = (int) Query::int($request, 'page', 1, \PHP_INT_MAX, 1);
        $limit = (int) Query::int($request, 'limit', 1, self::MAX_PAGE, 20);
        $criteria = null === $status ? [] : ['status' => SeasonStatus::from((string) $status)];
        $seasons = $this->em->getRepository(Season::class)->findBy($criteria, ['id' => 'DESC'], $limit, ($page - 1) * $limit);

        return new JsonResponse([
            'items' => array_map(static fn (Season $s): array => ['id' => $s->id(), 'status' => $s->status()->value, 'seed' => $s->seed(), 'speed' => $s->secondsPerTick(), 'tick' => $s->tick()], $seasons),
            'page' => $page,
            'limit' => $limit,
            'total' => $this->em->getRepository(Season::class)->count($criteria),
        ]);
    }

    #[Route('/api/v1/games', name: 'api_games_create', methods: ['POST'])]
    #[OA\Post(summary: 'Создать сезон в наборе', security: [['admin' => []]], requestBody: new OA\RequestBody(content: new OA\JsonContent(required: ['seed'], properties: [
        new OA\Property(property: 'seed', type: 'integer', minimum: 0, example: 46),
        new OA\Property(property: 'speed', description: 'Секунд на тик: 600 — обычно, 6 — сутки за 14,4 минуты, 1 — для скринкаста', type: 'integer', minimum: 1, maximum: 600, default: 600),
        new OA\Property(property: 'channel', description: 'Канал летописи: номер чата, у каналов он отрицательный', type: 'integer', nullable: true),
    ])))]
    #[OA\Response(response: 201, description: 'Сезон создан; Location — его адрес')]
    public function create(Request $request): JsonResponse
    {
        $this->admin->require($request);
        $data = $this->payload->read($request, new Assert\Collection([
            'seed' => [new Assert\NotNull(), new Assert\Type('int'), new Assert\PositiveOrZero()],
            'speed' => new Assert\Optional([new Assert\Type('int'), new Assert\Range(min: 1, max: 600)]),
            'channel' => new Assert\Optional(new Assert\Type('int')),
        ]));
        $season = $this->games->open((int) $data['seed'], (int) ($data['speed'] ?? 600), isset($data['channel']) ? (int) $data['channel'] : null);

        return new JsonResponse($this->view->state($season), Response::HTTP_CREATED, ['Location' => "/api/v1/games/{$season->id()}"]);
    }

    #[Route('/api/v1/games/{id<\d+>}/start', name: 'api_games_start', methods: ['POST'])]
    #[OA\Post(summary: 'Запустить сезон: пустые места займут боты', security: [['admin' => []]])]
    #[OA\Response(response: 202, description: 'Сезон идёт')]
    #[OA\Response(response: 409, description: 'Сезон уже запущен или завершён')]
    public function start(int $id, Request $request): JsonResponse
    {
        $this->admin->require($request);
        $season = $this->view->season($id);
        if (SeasonStatus::Recruiting !== $season->status()) {
            throw ApiProblem::conflict("Сезон {$id} уже запущен или завершён.");
        }
        $season = $this->games->start($id, $this->clock->now());

        return new JsonResponse($this->view->state($season), Response::HTTP_ACCEPTED);
    }

    #[Route('/api/v1/games/{id<\d+>}', name: 'api_game', methods: ['GET'])]
    #[OA\Get(summary: 'Сезон: день, тик, статус, дружины, держатель столицы')]
    #[OA\Response(response: 200, description: 'Состояние; ETag меняется с тиком')]
    #[OA\Response(response: 404, description: 'Нет такого сезона')]
    public function show(int $id, Request $request): Response
    {
        $season = $this->view->season($id);

        return $this->cached($request, $season, fn (): array => $this->view->state($season));
    }

    #[Route('/api/v1/games/{id<\d+>}/events', name: 'api_game_events', methods: ['GET'])]
    #[OA\Get(summary: 'Журнал событий; пока сезон идёт — только то, что уже было в канале', parameters: [
        new OA\Parameter(name: 'since', in: 'query', description: 'С этого тика', schema: new OA\Schema(type: 'integer', minimum: 0)),
        new OA\Parameter(name: 'type', in: 'query', schema: new OA\Schema(type: 'string', example: 'battle')),
        new OA\Parameter(name: 'band', in: 'query', description: 'Номер дружины', schema: new OA\Schema(type: 'integer', minimum: 0)),
        new OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 1000, default: 1000)),
    ])]
    #[OA\Response(response: 200, description: 'События по порядку')]
    public function events(int $id, Request $request): Response
    {
        $season = $this->view->season($id);
        $since = Query::int($request, 'since', 0, \PHP_INT_MAX);
        $band = Query::int($request, 'band', 0, 255);
        $limit = (int) Query::int($request, 'limit', 1, self::MAX_EVENTS, self::MAX_EVENTS);
        $type = $request->query->get('type');

        return $this->cached($request, $season, fn (): array => ['events' => $this->view->events($season, $since, null === $type ? null : (string) $type, $band, $limit)]);
    }

    #[Route('/api/v1/games/{id<\d+>}/map', name: 'api_game_map', methods: ['GET'])]
    #[OA\Get(summary: 'Карта: местность, деревни, дороги, опасности, столица. Открыта после конца сезона, админу — всегда')]
    #[OA\Response(response: 200, description: 'Карта')]
    #[OA\Response(response: 403, description: 'Карта ещё закрыта')]
    public function map(int $id, Request $request): JsonResponse
    {
        return new JsonResponse($this->view->map($this->open($id, $request)));
    }

    #[Route('/api/v1/games/{id<\d+>}/replay', name: 'api_game_replay', methods: ['GET'])]
    #[OA\Get(summary: 'Всё для страницы сезона одним ответом; доступ — как у карты')]
    #[OA\Response(response: 200, description: 'Карта, дружины по тикам, выпуски канала и донесения')]
    #[OA\Response(response: 403, description: 'Карта ещё закрыта')]
    public function replay(int $id, Request $request): Response
    {
        $season = $this->open($id, $request);

        return $this->cached($request, $season, fn (): array => $this->view->replay($season));
    }

    /** Сезон, чья карта открыта: после конца — всем, во время — только админу. */
    private function open(int $id, Request $request): Season
    {
        $season = $this->view->season($id);
        if (SeasonStatus::Finished !== $season->status() && !$this->admin->isAdmin($request)) {
            throw ApiProblem::forbidden('Карта откроется после конца сезона.');
        }

        return $season;
    }

    /**
     * Ответ с ETag по тику: клиент с тем же тиком получает 304 без тела.
     *
     * @param \Closure(): array<string, mixed> $body
     */
    private function cached(Request $request, Season $season, \Closure $body): Response
    {
        $response = new JsonResponse();
        $response->setEtag($this->view->etag($season));
        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response->setData($body());
    }
}
