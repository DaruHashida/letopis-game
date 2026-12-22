<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use Poka\Engine\Order\Nrav;

/** Нрав: три кнопки, у каждой — что даёт и чем платим (правило 24). */
final readonly class NravStage implements Stage
{
    public const NAME = 'nrav';

    public const TEXT = "Каким нравом идти?\nТихо — идём незаметно, от сильных уходим, но медленнее.\nТвёрдо — не бежим и никому не платим.\nЛихо — со слабых берём мзду, на равных нападаем.";

    /** @return list<array{string, string}> */
    public static function buttons(): array
    {
        return array_map(static fn (Nrav $nrav): array => [mb_convert_case($nrav->value, \MB_CASE_TITLE), 'n:'.$nrav->value], Nrav::cases());
    }

    public function screen(DialogContext $c): Screen
    {
        return new Screen(self::TEXT, [self::buttons(), [['Назад', 'b']]]);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if ('b' === $code) {
            return MenuStage::NAME;
        }
        $nrav = str_starts_with($code, 'n:') ? Nrav::tryFrom(substr($code, 2)) : null;
        if (null === $nrav) {
            return null;
        }
        $c->draft->setNrav($nrav->value);

        return ReviewStage::NAME;
    }
}
