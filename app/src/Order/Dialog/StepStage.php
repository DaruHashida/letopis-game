<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Какой шаг править, добавить или убрать. */
final readonly class StepStage implements Stage
{
    public const NAME = 'step';
    private const MAX_STEPS = 3;

    public function screen(DialogContext $c): Screen
    {
        $rows = [];
        foreach ($c->steps() as $i => $step) {
            $rows[] = [['Править шаг '.($i + 1), 's:'.$i], ['Убрать шаг '.($i + 1), 'del:'.$i]];
        }
        if (\count($c->steps()) < self::MAX_STEPS) {
            $rows[] = [['Добавить шаг', 'add']];
        }
        $rows[] = [['Назад', 'b']];

        return new Screen("Какой шаг править?\n".$c->orderText(), $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        $steps = $c->steps();
        [$what, $i] = explode(':', $code, 2) + [1 => ''];
        if (('s' === $what || 'del' === $what) && !isset($steps[(int) $i])) {
            return null;
        }

        return match ($what) {
            's' => $this->edit($c, (int) $i),
            'del' => $this->remove($c, $steps, (int) $i),
            'add' => \count($steps) < self::MAX_STEPS ? $this->edit($c, null) : null,
            'b' => MenuStage::NAME,
            default => null,
        };
    }

    private function edit(DialogContext $c, ?int $step): string
    {
        $c->draft->setEditingStep($step);

        return PlaceStage::NAME;
    }

    /** @param list<\Poka\Engine\Order\OrderStep> $steps */
    private function remove(DialogContext $c, array $steps, int $i): string
    {
        unset($steps[$i]);
        $c->setSteps($steps);

        return ReviewStage::NAME;
    }
}
