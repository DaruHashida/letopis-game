<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Скольких нанять: от одного до трёх, каждый следующий в том же селе дороже (правило 10). */
final readonly class CountStage implements Stage
{
    public const NAME = 'count';

    public function screen(DialogContext $c): Screen
    {
        $cost = $c->game->balance()->hireCost;
        $rows = [];
        foreach ([1, 2, 3] as $n) {
            $rows[] = [[\sprintf('%d — %d серебра', $n, $cost * $n * ($n + 1) / 2), 'c:'.$n]];
        }
        $rows[] = [['Назад', 'b']];

        return new Screen('Скольких нанять? Каждый следующий в том же селе дороже.', $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if ('b' === $code) {
            return ActionStage::NAME;
        }
        if (!\in_array($code, ['c:1', 'c:2', 'c:3'], true)) {
            return null;
        }
        $c->draft->setWip(['n' => (int) substr($code, 2)] + $c->draft->wip());

        return DeadlineStage::NAME;
    }
}
