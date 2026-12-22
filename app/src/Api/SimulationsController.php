<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Simulation;
use App\Entity\SimulationStatus;
use App\Simulation\RunSimulation;
use App\Simulation\SimulationRunner;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

/** Прогоны сезонов ботов через очередь (ТЗ 8.1): заявка — 202 и номер, итоги — по номеру, когда воркер прогонит. */
#[AsController]
#[OA\Tag(name: 'Прогоны')]
final readonly class SimulationsController
{
    private const MAX_SEASONS = 1000;
    /** Сколько прогонов может стоять в очереди и идти сразу (ТЗ 8.3): токен администратора один. */
    private const MAX_ACTIVE = 2;

    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
        private AdminToken $admin,
        private Payload $payload,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api/v1/simulations', name: 'api_simulations_create', methods: ['POST'])]
    #[OA\Post(summary: 'Поставить в очередь прогон сезонов ботов', security: [['admin' => []]], requestBody: new OA\RequestBody(content: new OA\JsonContent(required: ['seasons'], properties: [
        new OA\Property(property: 'seasons', type: 'integer', minimum: 1, maximum: 1000, example: 100),
        new OA\Property(property: 'seed', description: 'Номер первого сезона; дальше — подряд', type: 'integer', minimum: 0, default: 0),
        new OA\Property(property: 'roster', description: 'Стили по местам, ровно по числу дружин; без него — по сиду, как в game:simulate', type: 'array', items: new OA\Items(type: 'string', example: 'хозяйственник')),
        new OA\Property(property: 'overrides', description: 'Подмена чисел баланса', type: 'object', example: ['HUNT_RATE' => 0.6]),
    ])))]
    #[OA\Response(response: 202, description: 'Заявка в очереди; Location — адрес итогов')]
    #[OA\Response(response: 409, description: 'Уже идут два прогона')]
    #[OA\Response(response: 422, description: 'Данные не прошли проверку')]
    public function create(Request $request): JsonResponse
    {
        $this->admin->require($request);
        $styles = array_map(static fn (BotStyle $style): string => $style->name(), BotStyles::all());
        $data = $this->payload->read($request, new Assert\Collection([
            'seasons' => [new Assert\NotNull(), new Assert\Type('int'), new Assert\Range(min: 1, max: self::MAX_SEASONS)],
            'seed' => new Assert\Optional([new Assert\Type('int'), new Assert\PositiveOrZero()]),
            'roster' => new Assert\Optional([new Assert\Type('list'), new Assert\All(new Assert\Choice($styles))]),
            'overrides' => new Assert\Optional(new Assert\Type('array')),
        ]));
        $overrides = self::overrides($data['overrides'] ?? []);
        $roster = isset($data['roster']) ? array_values(array_map(strval(...), (array) $data['roster'])) : null;
        $bands = (int) ($overrides['BAND_COUNT'] ?? (new Balance())->bandCount);
        if (null !== $roster && \count($roster) !== $bands) {
            throw ApiProblem::invalid([['field' => 'roster', 'message' => "ровно {$bands} стилей — по числу дружин"]]);
        }
        $active = $this->em->getRepository(Simulation::class)->count(['status' => [SimulationStatus::Queued, SimulationStatus::Running]]);
        if ($active >= self::MAX_ACTIVE) {
            throw ApiProblem::conflict('Уже идут два прогона: дождитесь итогов.');
        }
        $simulation = new Simulation(self::uuid(), ['seasons' => (int) $data['seasons'], 'seed' => (int) ($data['seed'] ?? 0), 'roster' => $roster, 'overrides' => $overrides], $this->clock->now());
        $this->em->persist($simulation);
        $this->em->flush();
        $this->bus->dispatch(new RunSimulation($simulation->id()));

        return new JsonResponse(['id' => $simulation->id(), 'status' => $simulation->status()->value], Response::HTTP_ACCEPTED, ['Location' => "/api/v1/simulations/{$simulation->id()}"]);
    }

    #[Route('/api/v1/simulations/{id}', name: 'api_simulation', methods: ['GET'])]
    #[OA\Get(summary: 'Статус прогона и, когда готово, итоги: доля побед по стилям, доля найденных столиц, бои и выбывшие на сезон')]
    #[OA\Response(response: 200, description: 'Прогон')]
    #[OA\Response(response: 404, description: 'Нет такого прогона')]
    public function show(string $id): JsonResponse
    {
        $simulation = 1 === preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) ? $this->em->find(Simulation::class, $id) : null;
        if (null === $simulation) {
            throw ApiProblem::notFound("Нет прогона {$id}.");
        }

        return new JsonResponse([
            'id' => $simulation->id(),
            'status' => $simulation->status()->value,
            'params' => $simulation->params(),
            'result' => $simulation->result(),
            'created_at' => $simulation->createdAt()->format(\DATE_ATOM),
            'finished_at' => $simulation->finishedAt()?->format(\DATE_ATOM),
        ]);
    }

    /**
     * Подмена чисел баланса: только известные имена, целые поля — целыми числами.
     *
     * @param array<mixed> $overrides
     *
     * @return array<string, int|float>
     */
    private static function overrides(array $overrides): array
    {
        $known = SimulationRunner::overridable();
        $violations = [];
        $checked = [];
        foreach ($overrides as $name => $value) {
            [, $type] = $known[$name] ?? [null, null];
            if (null === $type) {
                $violations[] = ['field' => "overrides.{$name}", 'message' => 'нет такого числа баланса'];
            } elseif (!\is_int($value) && !('float' === $type && \is_float($value))) {
                $violations[] = ['field' => "overrides.{$name}", 'message' => 'int' === $type ? 'целое число' : 'число'];
            } else {
                $checked[(string) $name] = $value;
            }
        }
        if ([] !== $violations) {
            throw ApiProblem::invalid($violations);
        }

        return $checked;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
