<?php

declare(strict_types=1);

namespace App\Order;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Order\TargetKind;

/**
 * Шаги наказа в JSON — для band_order и черновика: куда (вид, клетка или сторона), что, до какого часа, сколько нанять.
 *
 * @phpstan-type StepData array{to: string, x?: int, y?: int, side?: int, do: string, till: string, n: int}
 */
final class OrderCodec
{
    /**
     * @param list<OrderStep> $steps
     *
     * @return list<StepData>
     */
    public static function encode(array $steps): array
    {
        return array_map(static fn (OrderStep $step): array => [
            'to' => $step->target->kind->value,
            ...(null === $step->target->cell ? [] : ['x' => $step->target->cell->x, 'y' => $step->target->cell->y]),
            ...(null === $step->target->side ? [] : ['side' => $step->target->side->value]),
            'do' => $step->action->value,
            'till' => $step->deadline->value,
            'n' => $step->count,
        ], $steps);
    }

    /**
     * @param list<array<string, mixed>> $data
     *
     * @return list<OrderStep>
     */
    public static function decode(array $data): array
    {
        return array_map(static fn (array $step): OrderStep => new OrderStep(
            self::target($step),
            Action::from((string) $step['do']),
            Deadline::from((string) $step['till']),
            (int) $step['n'],
        ), $data);
    }

    /** @param array<string, mixed> $step */
    private static function target(array $step): StepTarget
    {
        return match (TargetKind::from((string) $step['to'])) {
            TargetKind::Place => StepTarget::place(new Cell((int) $step['x'], (int) $step['y'])),
            TargetKind::Side => StepTarget::side(Side::from((int) $step['side'])),
            TargetKind::Capital => StepTarget::capital(),
            TargetKind::Road => StepTarget::road(),
        };
    }
}
