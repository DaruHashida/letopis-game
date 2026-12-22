<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Выбранный замысел: его шаги («Подробнее») и нрав. Нажатие нрава отдаёт наказ — два нажатия на всё. */
final readonly class IdeaStage implements Stage
{
    public const NAME = 'idea';

    public function screen(DialogContext $c): Screen
    {
        $title = $c->draft->ideas()[(int) ($c->draft->wip()['idea'] ?? 0)]['title'] ?? '';
        $steps = explode("\n", $c->orderText());
        array_pop($steps);

        return new Screen(
            "Замысел «{$title}». Шаги:\n".implode("\n", $steps)."\n\n".NravStage::TEXT,
            [NravStage::buttons(), [['Поправить шаги', 'fix']], [['Назад', 'b']]],
        );
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if (str_starts_with($code, 'n:') && null !== \Poka\Engine\Order\Nrav::tryFrom(substr($code, 2))) {
            $c->draft->setNrav(substr($code, 2));
            $c->draft->setWip(null);

            return $c->confirm('замысел');
        }

        return match ($code) {
            'fix' => MenuStage::NAME,
            'b' => IdeasStage::NAME,
            default => null,
        };
    }
}
