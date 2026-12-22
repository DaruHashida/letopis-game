<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\TargetKind;

/** Наказ словами — в донесении, в замыслах и в диалоге наказа. Места дружина называет по тому, что знала к тику $tick. */
final class OrderWords
{
    /** Шаг наказа словами: «промышлять в лесу к северу от Каменки, пока мешки не полны». */
    public static function step(Places $places, int $bandId, int $tick, OrderStep $step): string
    {
        $target = $step->target;
        $action = PhraseBook::ACT_WORD[$step->action->value];
        $where = match ($target->kind) {
            TargetKind::Side => PhraseBook::ON8[$target->side?->word() ?? ''],
            TargetKind::Road => 'по старой дороге',
            TargetKind::Capital => '',
            TargetKind::Place => $places->place($target->cell ?? throw new \LogicException('Место без клетки.'), $bandId, $tick),
        };
        if (TargetKind::Capital === $target->kind) {
            $action = match ($step->action) {
                Action::Take => 'взять столицу',
                Action::Siege => 'осадить столицу',
                Action::Hold => 'держать столицу',
                default => $action.' у столицы',
            };
        }
        $tail = Deadline::UntilDone === $step->deadline
            ? (Action::Hunt === $step->action ? 'пока мешки не полны' : '')
            : PhraseBook::DEADLINE_WORD[$step->deadline->value];
        if ('' === $where) {
            return $action.('' === $tail ? '' : " {$tail}");
        }

        return "{$action} {$where}".('' === $tail ? '' : ", {$tail}");
    }

    /** Наказ игроку: шаги по строкам, с числом нанятых, и нрав. */
    public static function order(Places $places, int $bandId, int $tick, Order $order): string
    {
        $lines = [];
        foreach ($order->steps as $i => $step) {
            $hire = Action::SellAndHire === $step->action ? " (нанять {$step->count})" : '';
            $lines[] = ($i + 1).'. '.Words::cap(self::step($places, $bandId, $tick, $step)).$hire;
        }
        $lines[] = 'Нрав: '.$order->nrav->value.'.';

        return implode("\n", $lines);
    }
}
