<?php

declare(strict_types=1);

namespace Poka\Engine\Bot\Style;

use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\PublicInfo;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\Random\RandomSource;

/**
 * Случайный: 1–3 случайных годных шага и случайный нрав. Нижняя планка баланса — выигрывать не должен.
 */
final readonly class RandomStyle implements BotStyle
{
    private const PLACE = 'место';
    private const SIDE = 'сторона';
    private const HERE = 'на месте';
    private const ROAD = 'дорога';
    private const CAPITAL = 'столица';

    public function name(): string
    {
        return 'случайный';
    }

    public function order(BandView $me, PublicInfo $info, RandomSource $rng): Order
    {
        $steps = [];
        for ($i = $rng->int(1, 3); $i > 0; --$i) {
            $step = match ($rng->pick([self::PLACE, self::PLACE, self::SIDE, self::HERE, self::ROAD, self::CAPITAL])) {
                self::PLACE => $this->place($me, $rng),
                self::SIDE => new OrderStep(
                    StepTarget::side($rng->pick([Side::North, Side::South, Side::West, Side::East, Side::NorthEast, Side::SouthWest])),
                    Action::Explore,
                    $rng->pick([Deadline::Noon, Deadline::Morning]),
                ),
                self::HERE => $this->here($me, $rng),
                self::ROAD => $me->knowsRoad() ? new OrderStep(StepTarget::road(), Action::Go, Deadline::Morning) : null,
                self::CAPITAL => null === $me->capital() ? null : new OrderStep(
                    StepTarget::capital(),
                    $rng->pick([Action::Take, Action::Siege, Action::Hold]),
                    Deadline::Morning,
                ),
            };
            if (null !== $step) {
                $steps[] = $step;
            }
        }

        return new Order($rng->pick([Nrav::Quiet, Nrav::Firm, Nrav::Bold]), $steps);
    }

    /** Случайная известная клетка и годное для неё дело; в горах и столице ничего не сделать. */
    private function place(BandView $me, RandomSource $rng): ?OrderStep
    {
        $known = array_keys($me->terrains());
        if ([] === $known) {
            return null;
        }
        $cell = Cell::fromKey($rng->pick($known));
        $actions = OrderValidator::atTerrain($me->terrain($cell));
        if ([] === $actions) {
            return null;
        }

        return new OrderStep(
            StepTarget::place($cell),
            $rng->pick($actions),
            $rng->pick([Deadline::UntilDone, Deadline::Noon, Deadline::Evening, Deadline::Morning]),
        );
    }

    /** Засада или застава там, где стоит, если их тут можно поставить. */
    private function here(BandView $me, RandomSource $rng): ?OrderStep
    {
        if (!\in_array(Action::Ambush, OrderValidator::atTerrain($me->terrain($me->pos())), true)) {
            return null;
        }

        return new OrderStep(
            StepTarget::place($me->pos()),
            $rng->pick([Action::Ambush, Action::TollPost]),
            $rng->pick([Deadline::Noon, Deadline::Morning]),
        );
    }
}
