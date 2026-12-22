<?php

declare(strict_types=1);

namespace Poka\Engine\Decision;

use Poka\Engine\Band\Band;
use Poka\Engine\Decision\Rule\DecisionRule;
use Poka\Engine\Engine\TickContext;

/**
 * Воевода выбирает намерение на тик: правила сверху вниз, первое сработавшее. Правило 05.
 */
final readonly class Voevoda
{
    /** @param non-empty-list<DecisionRule> $rules последнее срабатывает всегда */
    public function __construct(private array $rules)
    {
    }

    /** Решение и правило, что его дало, записывает в контекст тика. */
    public function decide(Band $band, TickContext $ctx): void
    {
        foreach ($this->rules as $rule) {
            $intent = $rule->decide($band, $ctx);
            if (null !== $intent) {
                $ctx->decide($band->id(), $intent, $rule->motive());

                return;
            }
        }

        throw new \LogicException('Последнее правило воеводы должно решать всегда.');
    }
}
