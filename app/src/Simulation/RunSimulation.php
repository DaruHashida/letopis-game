<?php

declare(strict_types=1);

namespace App\Simulation;

/** Прогнать заказанные через API сезоны. */
final readonly class RunSimulation
{
    public function __construct(public string $id)
    {
    }
}
