<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Свой наказ: что сейчас в черновике и что с ним делать. */
final readonly class MenuStage implements Stage
{
    public const NAME = 'menu';

    /** «Как вчера»: вчерашний наказ — и сразу в силу. */
    public static function asYesterday(DialogContext $c): string
    {
        $order = $c->yesterday();
        $c->setSteps($order->steps ?? []);
        if (null !== $order) {
            $c->draft->setNrav($order->nrav->value);
        }

        return $c->confirm('как вчера');
    }

    public function screen(DialogContext $c): Screen
    {
        $rows = [[['Как вчера', 'y']], [['Править шаг', 'e'], ['Нрав', 'r']], [['Новый план', 'new'], ['Отправить', 'ok']]];
        if ([] !== $c->draft->ideas()) {
            $rows[] = [['Назад к замыслам', 'b']];
        }

        return new Screen("Наказ к 21:00:\n".$c->orderText(), $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if ('new' === $code) {
            $c->setSteps([]);
            $c->draft->setEditingStep(null);

            return PlaceStage::NAME;
        }

        return match ($code) {
            'y' => self::asYesterday($c),
            'e' => StepStage::NAME,
            'r' => NravStage::NAME,
            'ok' => ReviewStage::NAME,
            'b' => [] === $c->draft->ideas() ? null : IdeasStage::NAME,
            default => null,
        };
    }
}
