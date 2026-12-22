<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Замыслы, что воевода принёс вечером, и выход к своему наказу. */
final readonly class IdeasStage implements Stage
{
    public const NAME = 'ideas';

    public function screen(DialogContext $c): Screen
    {
        $rows = [];
        foreach ($c->draft->ideas() as $i => $idea) {
            $rows[] = [[($i + 1).'. '.$idea['title'], 'i:'.$i]];
        }
        $rows[] = [['Как вчера', 'y'], ['Свой наказ', 'own']];

        return new Screen($c->draft->cards(), $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if (str_starts_with($code, 'i:') && isset($c->draft->ideas()[(int) substr($code, 2)])) {
            $c->draft->setWip(['idea' => (int) substr($code, 2)]);
            $c->draft->setSteps($c->draft->ideas()[(int) substr($code, 2)]['steps']);

            return IdeaStage::NAME;
        }

        return match ($code) {
            'y' => MenuStage::asYesterday($c),
            'own' => MenuStage::NAME,
            default => null,
        };
    }
}
