<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

use Poka\Engine\Band\Band;
use Poka\Engine\World\Terrain;
use Poka\Engine\World\World;

/**
 * Таблица «куда → что» из правила 04: годится ли наказ этой дружине.
 */
final readonly class OrderValidator
{
    private const MAX_STEPS = 3;
    private const MAX_HIRE = 3;

    public function __construct(private World $world)
    {
    }

    /** @throws InvalidOrder */
    public function check(Order $order, Band $band): void
    {
        if (\count($order->steps) > self::MAX_STEPS) {
            throw new InvalidOrder(\sprintf('В наказе не больше %d шагов.', self::MAX_STEPS));
        }
        foreach ($order->steps as $i => $step) {
            if (!\in_array($step->action, $this->allowed($step->target, $band), true)) {
                throw new InvalidOrder(\sprintf('Шаг %d: «%s» здесь не сделать.', $i + 1, $step->action->value));
            }
            if ($step->action->hires() && ($step->count < 1 || $step->count > self::MAX_HIRE)) {
                throw new InvalidOrder(\sprintf('Шаг %d: нанимают от 1 до %d человек.', $i + 1, self::MAX_HIRE));
            }
        }
    }

    /** @return list<Action> */
    private function allowed(StepTarget $target, Band $band): array
    {
        $knowledge = $band->knowledge();

        return match ($target->kind) {
            TargetKind::Place => null === $target->cell ? [] : self::atTerrain($knowledge->terrain($target->cell)),
            TargetKind::Here => self::atTerrain($this->world->terrain($band->pos())),
            TargetKind::Capital => $knowledge->capitalKnown() ? [Action::Take, Action::Siege, Action::Hold] : [],
            TargetKind::Side => null === $target->side ? [] : [Action::Explore],
            TargetKind::Road => \in_array(Terrain::Road, $knowledge->terrains(), true) ? [Action::Go] : [],
        };
    }

    /**
     * Поле и болото — только для засады, заставы и стоянки: так их ставят боты, а игрок — шагом «здесь».
     *
     * @return list<Action>
     */
    private static function atTerrain(?Terrain $terrain): array
    {
        return match ($terrain) {
            Terrain::Village => [Action::Sell, Action::SellAndHire, Action::Hire, Action::Heal, Action::Ask, Action::Wait, Action::Rest],
            Terrain::Forest => [Action::Hunt, Action::BigGame, Action::Ambush, Action::TollPost, Action::Wait, Action::Rest],
            Terrain::Road => [Action::Ambush, Action::TollPost, Action::Wait],
            Terrain::Field, Terrain::Swamp => [Action::Ambush, Action::TollPost, Action::Wait, Action::Rest],
            Terrain::Capital => [Action::Wait],
            Terrain::Mountains, null => [],
        };
    }
}
