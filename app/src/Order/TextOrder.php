<?php

declare(strict_types=1);

namespace App\Order;

use App\Chronicle\PhraseBook;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\BotKit;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\Deadline;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Order\StepTarget;
use Poka\Engine\World\World;

/**
 * Наказ одной строкой (ТЗ 6.5): «лес у Березника: промышлять; Овражье: продать, нанять 2; на северо-восток: разведать до вечера; лихо».
 * Места и действия узнаются по началу слова, без учёта регистра, и только среди того, что знает дружина.
 */
final readonly class TextOrder
{
    private const MAX_STEPS = 3;

    private const ACTIONS = [
        'промышлять' => Action::Hunt,
        'продать' => Action::Sell,
        'расспросить' => Action::Ask,
        'засада' => Action::Ambush,
        'застава' => Action::TollPost,
        'взять' => Action::Take,
        'осадить' => Action::Siege,
        'держать' => Action::Hold,
        'разведать' => Action::Explore,
        'идти' => Action::Go,
    ];

    private const DEADLINES = ['до утра' => Deadline::Morning, 'до полудня' => Deadline::Noon, 'до вечера' => Deadline::Evening];

    private const NRAVS = ['тихо' => Nrav::Quiet, 'твердо' => Nrav::Firm, 'лихо' => Nrav::Bold];

    public function __construct(private BandView $me, private World $world)
    {
    }

    /** @return Order|string наказ или что в строке непонятно */
    public function parse(string $text, Nrav $previous): Order|string
    {
        $parts = array_values(array_filter(array_map('trim', explode(';', mb_strtolower(str_replace('ё', 'е', $text)))), static fn (string $part): bool => '' !== $part));
        $nrav = $previous;
        if ([] !== $parts && !str_contains($parts[\count($parts) - 1], ':')) {
            $word = (string) array_pop($parts);
            $nrav = self::match($word, self::NRAVS) ?? "Не понял нрав «{$word}»: напиши «тихо», «твёрдо» или «лихо».";
            if (\is_string($nrav)) {
                return $nrav;
            }
        }
        if ([] === $parts) {
            return 'В наказе нет шагов. Пример: /наказ лес у Березника: промышлять; Овражье: продать, нанять 2; твёрдо';
        }
        if (\count($parts) > self::MAX_STEPS) {
            return 'В наказе не больше трёх шагов.';
        }
        $steps = [];
        foreach ($parts as $i => $part) {
            $step = $this->step($part);
            if (\is_string($step)) {
                return \sprintf('Шаг %d «%s»: %s', $i + 1, $part, $step);
            }
            $steps[] = $step;
        }

        return new Order($nrav, $steps);
    }

    private function step(string $part): OrderStep|string
    {
        if (!str_contains($part, ':')) {
            return 'нужно «место: что делать».';
        }
        [$where, $what] = array_map('trim', explode(':', $part, 2));
        $deadline = Deadline::UntilDone;
        foreach (self::DEADLINES as $words => $value) {
            if (str_ends_with($what, $words)) {
                $deadline = $value;
                $what = trim(mb_substr($what, 0, -mb_strlen($words)));
            }
        }
        $count = 1 === preg_match('/нанять\s*(\d)/u', $what, $m) ? (int) $m[1] : null;
        $first = (preg_split('/[\s,]+/u', $what) ?: [''])[0];
        $action = self::match($first, self::ACTIONS);
        if (null === $action) {
            return "не понял, что делать: «{$first}».";
        }
        if (Action::Sell === $action && null !== $count) {
            $action = Action::SellAndHire;
        }
        $target = $this->target($where);
        if (\is_string($target)) {
            return $target;
        }
        $step = new OrderStep($target, $action, $deadline, $count ?? 1);

        return \in_array($action, $this->allowed($target), true) ? $step : \sprintf('«%s» там не сделать.', $first);
    }

    private function target(string $where): StepTarget|string
    {
        if (str_starts_with($where, 'столиц')) {
            return null === $this->me->capital() ? 'столицу мы ещё не нашли.' : StepTarget::capital();
        }
        if (str_contains($where, 'дорог')) {
            return $this->me->knowsRoad() ? StepTarget::road() : 'старой дороги мы ещё не видели.';
        }
        foreach (Side::cases() as $side) {
            if (\in_array($where, [PhraseBook::ON8[$side->word()], $side->word()], true)) {
                return StepTarget::side($side);
            }
        }
        $forest = str_starts_with($where, 'лес');
        $name = $forest ? trim((string) preg_replace('/^лес\w*\s*(у|под|возле|около)?\s*/u', '', $where)) : $where;
        $village = $this->village($name);
        if (null === $village) {
            return '' === $name ? 'у какой деревни лес?' : "не знаем такого места: «{$name}».";
        }
        if (!$forest) {
            return StepTarget::place($village);
        }
        $forests = (new BotKit())->forests($this->me);
        usort($forests, static fn (Cell $a, Cell $b): int => $a->manh($village) <=> $b->manh($village));

        return [] === $forests ? 'не знаем леса, где есть зверь.' : StepTarget::place($forests[0]);
    }

    /** Известная деревня по началу названия, как оно есть или в родительном: «овра» → Овражье, «у Березника» → Березник. */
    private function village(string $name): ?Cell
    {
        if ('' === $name) {
            return null;
        }
        foreach ((new BotKit())->villages($this->me) as $cell) {
            $known = $this->world->villageAt($cell)?->name() ?? '';
            foreach ([$known, PhraseBook::VILLAGES[$known][0] ?? $known] as $form) {
                if (str_starts_with(mb_strtolower(str_replace('ё', 'е', $form)), $name)) {
                    return $cell;
                }
            }
        }

        return null;
    }

    /** @return list<Action> */
    private function allowed(StepTarget $target): array
    {
        return match ($target->kind->value) {
            'столица' => [Action::Take, Action::Siege, Action::Hold],
            'сторона' => [Action::Explore],
            'дорога' => [Action::Go],
            default => OrderValidator::atTerrain($this->me->terrain($target->cell ?? new Cell(-1, -1))),
        };
    }

    /**
     * @template T
     *
     * @param array<string, T> $words
     *
     * @return T|null
     */
    private static function match(string $word, array $words): mixed
    {
        foreach ($words as $full => $value) {
            if ('' !== $word && str_starts_with($full, $word)) {
                return $value;
            }
        }

        return null;
    }
}
