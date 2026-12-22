<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Chronicle\PhraseBook;
use App\Chronicle\Words;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\TargetKind;

/** «Что делать в X?» — только то, что там можно (правило 04). */
final readonly class ActionStage implements Stage
{
    public const NAME = 'action';

    /** @return list<Action> */
    private static function allowed(DialogContext $c): array
    {
        $wip = $c->draft->wip();
        if (TargetKind::Capital->value === ($wip['to'] ?? null)) {
            return [Action::Take, Action::Siege, Action::Hold];
        }

        return OrderValidator::atTerrain($c->band->knowledge()->terrain(new Cell((int) ($wip['x'] ?? -1), (int) ($wip['y'] ?? -1))));
    }

    public function screen(DialogContext $c): Screen
    {
        $wip = $c->draft->wip();
        $where = TargetKind::Capital->value === ($wip['to'] ?? null) ? 'у столицы' : $c->place(new Cell((int) ($wip['x'] ?? 0), (int) ($wip['y'] ?? 0)));
        $rows = array_map(static fn (Action $action): array => [[Words::cap(PhraseBook::ACT_WORD[$action->value]), 'a:'.$action->value]], self::allowed($c));
        $rows[] = [['Назад', 'b']];

        return new Screen("Что делать {$where}?", $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if ('b' === $code) {
            return PlaceStage::NAME;
        }
        $action = str_starts_with($code, 'a:') ? Action::tryFrom(substr($code, 2)) : null;
        if (null === $action || !\in_array($action, self::allowed($c), true)) {
            return null;
        }
        $c->draft->setWip(['do' => $action->value] + $c->draft->wip());

        return Action::SellAndHire === $action ? CountStage::NAME : DeadlineStage::NAME;
    }
}
