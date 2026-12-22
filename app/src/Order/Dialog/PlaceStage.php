<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Chronicle\Words;
use Poka\Engine\Bot\BotKit;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\TargetKind;

/** «Шаг N. Куда?» — только то, что дружина знает: деревни, ближние леса, старая дорога, столица, сторона света. */
final readonly class PlaceStage implements Stage
{
    public const NAME = 'place';
    private const FORESTS = 4;

    public function screen(DialogContext $c): Screen
    {
        $kit = new BotKit();
        $places = [];
        foreach ($kit->villages($c->view) as $village) {
            $places[] = [$c->game->world()->villageAt($village)?->name() ?? '', 'p:'.$village->x.','.$village->y];
        }
        $forests = $kit->forests($c->view);
        usort($forests, static fn (Cell $a, Cell $b): int => $a->manh($c->band->pos()) <=> $b->manh($c->band->pos()));
        foreach (\array_slice($forests, 0, self::FORESTS) as $forest) {
            $places[] = [Words::cap($c->place($forest)), 'p:'.$forest->x.','.$forest->y];
        }
        if ($c->view->knowsRoad()) {
            $places[] = ['По старой дороге', 'road'];
        }
        if (null !== $c->view->capital()) {
            $places[] = ['Столица', 'cap'];
        }
        $places[] = ['Сторона света…', 'side'];
        $rows = array_map(static fn (array $place): array => [$place], $places);
        $rows[] = [['Назад', 'b']];

        return new Screen('Шаг '.(($c->draft->editingStep() ?? \count($c->steps())) + 1).'. Куда?', $rows);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if (1 === preg_match('/^p:(\d+),(\d+)$/', $code, $m)) {
            $cell = new Cell((int) $m[1], (int) $m[2]);
            if ([] === OrderValidator::atTerrain($c->band->knowledge()->terrain($cell))) {
                return null;
            }
            $c->draft->setWip(['to' => TargetKind::Place->value, 'x' => $cell->x, 'y' => $cell->y]);

            return ActionStage::NAME;
        }

        return match ($code) {
            'road' => $c->view->knowsRoad() ? $this->road($c) : null,
            'cap' => null === $c->view->capital() ? null : $this->capital($c),
            'side' => SideStage::NAME,
            'b' => MenuStage::NAME,
            default => null,
        };
    }

    private function road(DialogContext $c): string
    {
        $c->draft->setWip(['to' => TargetKind::Road->value, 'do' => Action::Go->value]);

        return DeadlineStage::NAME;
    }

    private function capital(DialogContext $c): string
    {
        $c->draft->setWip(['to' => TargetKind::Capital->value]);

        return ActionStage::NAME;
    }
}
