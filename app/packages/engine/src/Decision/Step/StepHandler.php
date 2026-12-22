<?php

declare(strict_types=1);

namespace Poka\Engine\Decision\Step;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Intent\Intent;
use Poka\Engine\Engine\TickContext;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\PlanCursor;

/**
 * Как выполнять одно «что» шага наказа. Правило 04, таблица обработчиков.
 */
interface StepHandler
{
    /** @param Cell|null $target клетка шага; у «стороны» и «дороги» её нет */
    public function isDone(Band $band, OrderStep $step, ?Cell $target, PlanCursor $plan): bool;

    /** Для «места» и «здесь» зовётся, когда дружина уже в клетке шага. null — «не вышло». */
    public function act(Band $band, OrderStep $step, ?Cell $target, TickContext $ctx): ?Intent;
}
