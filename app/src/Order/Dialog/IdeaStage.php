<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Order\OrderCodec;
use Poka\Engine\Order\Nrav;

/**
 * Наказ из замыслов: каждый замысел — шаг, до трёх по порядку; нрав отдаёт наказ. Замысел и нрав — два нажатия.
 * «Отлежаться» шагов не даёт и с другими не складывается.
 */
final readonly class IdeaStage implements Stage
{
    public const NAME = 'idea';
    private const MAX_STEPS = 3;

    public function screen(DialogContext $c): Screen
    {
        $rows = [NravStage::buttons()];
        $more = $this->canAdd($c);
        foreach ($more ? $c->draft->ideas() : [] as $i => $idea) {
            if ([] !== $idea['steps']) {
                $rows[] = [['+ '.$idea['title'], 'i:'.$i]];
            }
        }
        $rows[] = [['Убрать последний', 'undo'], ['Поправить шаги', 'fix']];
        $rows[] = [['Назад', 'b']];
        $steps = explode("\n", $c->orderText());
        array_pop($steps);

        return new Screen(
            "Наказ на завтра:\n".implode("\n", $steps)."\n\n".NravStage::TEXT.($more ? "\n\nИли добавь ещё дело — пойдёт следующим шагом." : ''),
            $rows,
        );
    }

    public function press(DialogContext $c, string $code): ?string
    {
        $steps = $c->steps();
        if (str_starts_with($code, 'i:')) {
            $idea = $c->draft->ideas()[(int) substr($code, 2)] ?? null;
            if (null === $idea || [] === $idea['steps'] || !$this->canAdd($c)) {
                return null;
            }
            $c->setSteps([...$steps, ...OrderCodec::decode($idea['steps'])]);

            return self::NAME;
        }
        if (str_starts_with($code, 'n:') && null !== Nrav::tryFrom(substr($code, 2))) {
            $c->draft->setNrav(substr($code, 2));

            return $c->confirm('замысел');
        }
        if ('undo' === $code) {
            array_pop($steps);
            $c->setSteps($steps);

            return [] === $steps ? IdeasStage::NAME : self::NAME;
        }

        return match ($code) {
            'fix' => MenuStage::NAME,
            'b' => IdeasStage::NAME,
            default => null,
        };
    }

    /** Добавить можно, пока шагов меньше трёх; к «Отлежаться» — нельзя. */
    private function canAdd(DialogContext $c): bool
    {
        $count = \count($c->steps());

        return $count > 0 && $count < self::MAX_STEPS;
    }
}
