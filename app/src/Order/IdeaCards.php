<?php

declare(strict_types=1);

namespace App\Order;

use App\Chronicle\History;
use App\Chronicle\OrderWords;
use App\Chronicle\PhraseBook;
use App\Chronicle\Places;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Bot\Gain;
use Poka\Engine\Bot\IdeaKind;
use Poka\Engine\Bot\PlanIdea;
use Poka\Engine\Bot\Risk;
use Poka\Engine\Bot\Sighting;
use Poka\Engine\Engine\Game;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\World\OldTimersWords;

/**
 * Замыслы словами воеводы (правило 24): что сделаем, что дадим, чем рискуем. Без чисел — только места и дни.
 */
final readonly class IdeaCards
{
    public const TITLES = [
        'промысел' => 'Промысел',
        'продать' => 'Продать меха',
        'расспросить' => 'Расспросить стариков',
        'поиск' => 'Искать столицу',
        'застава' => 'Застава у торга',
        'засада' => 'Засада на дороге',
        'пост' => 'Пост на дороге к столице',
        'осада' => 'Осадить столицу',
        'взять' => 'Взять столицу',
        'держать' => 'Держать столицу',
        'найм' => 'Набрать людей',
        'отдых' => 'Отлежаться и лечиться',
    ];

    private const GAINS = [
        'хватит нанять одного' => 'хватит нанять одного',
        'хватит на двоих' => 'хватит на двоих',
        'казна наполнится' => 'казна наполнится',
        'слава будет' => 'слава будет',
        'слава большая' => 'слава большая, к концу похода дороже',
        'столица' => 'можем найти столицу первыми',
        'старики скажут' => 'старики скажут, в какой стороне столица и далеко ли',
        'будет кем воевать' => 'будет кем воевать',
        'раненые встанут на ноги' => 'раненые встанут на ноги',
    ];

    private const RISKS = [
        'раненые' => 'раненых не лечим — слабые не дойдут',
        'казны на вечер' => 'казны хватит на один вечер',
        'платить нечем' => 'платить людям будет нечем',
        'голод в городе' => 'в городе голод: долго не высидим',
        'ищут и другие' => 'столицу ищут и другие',
        'их больше' => 'их больше: в чистом поле не устоим',
        'их больше, но засада' => 'их больше, но из засады бьём крепче — как кости лягут',
        'вровень' => 'силы равны — как кости лягут',
        'их меньше' => 'их меньше, должны одолеть',
        'их меньше, но твёрдо' => 'их меньше, но они стоят насмерть — платить не станут',
        'стены' => 'за стенами они сильнее, чем кажутся',
        'риск малый' => 'риск малый',
    ];

    private Places $places;

    public function __construct(private Game $game, private BandView $me, private int $tick)
    {
        $this->places = new Places($game, new History([], []));
    }

    /**
     * Кого дружина видела: встречи из журнала.
     *
     * @return list<Sighting>
     */
    public static function sightings(History $history, int $bandId): array
    {
        $seen = [];
        foreach ($history->ofBand($bandId) as $e) {
            if ('meet' === $e->type && $bandId === $e->band()) {
                $seen[] = new Sighting($e->tick, $e->int('other'), $e->cell(), $e->int('on'), $e->flag('stronger'));
            }
        }

        return $seen;
    }

    /** @param list<PlanIdea> $ideas */
    public function text(array $ideas): string
    {
        $cards = [];
        foreach ($ideas as $i => $idea) {
            $risk = Risk::Small === $idea->risk ? 'Риск малый.' : 'Рискуем: '.$this->risk($idea).'.';
            $cards[] = \sprintf("%d. %s\nСделаем: %s.\nДадим: %s.\n%s", $i + 1, self::TITLES[$idea->kind->value], $this->what($idea), $this->gain($idea), $risk);
        }

        if ([] === $cards) {
            return 'Замыслов на завтра у воеводы нет. Можно идти как вчера или отдать свой наказ.';
        }

        return "Воевода принёс замыслы на завтра — дела на день. Выбери до трёх по порядку, потом нрав. Лучшего воевода не называет: у каждого своя выгода и свой риск.\n\n".implode("\n\n", $cards);
    }

    private function what(PlanIdea $idea): string
    {
        if (IdeaKind::Rest === $idea->kind) {
            return 'встанем лагерем, раненых перевяжем';
        }

        return implode(', ', array_map(fn (OrderStep $step): string => OrderWords::step($this->places, $this->me->id(), $this->tick, $step), $idea->steps));
    }

    private function gain(PlanIdea $idea): string
    {
        if (Gain::Capital === $idea->gain && null !== $idea->heard) {
            $words = OldTimersWords::about($idea->heard, $this->game->world()->capital()->cell());

            return \sprintf('можем найти столицу первыми: старики %s говорят — %s, %s', $this->places->village($idea->heard)[2], PhraseBook::ON8[$words->side->word()], PhraseBook::FAR[$words->distance->value]);
        }

        return self::GAINS[$idea->gain->value];
    }

    private function risk(PlanIdea $idea): string
    {
        return match ($idea->risk) {
            Risk::Danger => null === $idea->place ? 'на пути беда' : \sprintf('%s — %s', $this->places->place($idea->place, $this->me->id(), $this->tick), PhraseBook::DANGERS[$this->game->world()->dangerAt($idea->place)->value ?? ''][0] ?? 'гиблое место'),
            Risk::Cheap => null === $idea->place ? 'меха вчера продали много — дадут мало' : \sprintf('%s вчера продали много — дадут мало', $this->places->village($idea->place)[2]),
            Risk::Others => null === $idea->band ? 'рядом ходят чужие, их больше' : \sprintf('рядом ходят люди %s, их больше', PhraseBook::genitive($this->game->band($idea->band)->prince())),
            default => self::RISKS[$idea->risk->value],
        };
    }
}
