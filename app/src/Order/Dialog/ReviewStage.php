<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Наказ целиком перед отправкой. */
final readonly class ReviewStage implements Stage
{
    public const NAME = 'review';

    public function screen(DialogContext $c): Screen
    {
        return new Screen(
            "Наказ целиком:\n".$c->orderText()."\n\nПлан идёт по кругу: сделав последний шаг, дружина снова берётся за первый.",
            [[['Отправить', 'ok'], ['Поправить', 'fix']]],
        );
    }

    public function press(DialogContext $c, string $code): ?string
    {
        return match ($code) {
            'ok' => $c->confirm('свой'),
            'fix' => MenuStage::NAME,
            default => null,
        };
    }
}
