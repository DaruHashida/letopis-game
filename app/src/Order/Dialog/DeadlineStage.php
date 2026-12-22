<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Chronicle\PhraseBook;
use App\Chronicle\Words;
use App\Order\OrderCodec;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\TargetKind;

/** До какого часа; собранный шаг встаёт в наказ. */
final readonly class DeadlineStage implements Stage
{
    public const NAME = 'deadline';

    public function screen(DialogContext $c): Screen
    {
        $rows = array_map(static fn (Deadline $deadline): array => [[Words::cap(PhraseBook::DEADLINE_WORD[$deadline->value]), 'd:'.$deadline->value]], Deadline::cases());
        $rows[] = [['Назад', 'b']];

        return new Screen('До какого часа?', $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        $wip = $c->draft->wip();
        if ('b' === $code) {
            return match ($wip['to'] ?? null) {
                TargetKind::Side->value => SideStage::NAME,
                TargetKind::Road->value => PlaceStage::NAME,
                default => Action::SellAndHire->value === ($wip['do'] ?? null) ? CountStage::NAME : ActionStage::NAME,
            };
        }
        $deadline = str_starts_with($code, 'd:') ? Deadline::tryFrom(substr($code, 2)) : null;
        if (null === $deadline || !isset($wip['to'], $wip['do'])) {
            return null;
        }
        $c->commitStep(OrderCodec::decode([['till' => $deadline->value, 'n' => $wip['n'] ?? 1] + $wip])[0]);

        return ReviewStage::NAME;
    }
}
