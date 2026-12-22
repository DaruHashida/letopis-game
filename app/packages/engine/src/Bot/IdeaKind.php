<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

/**
 * Замыслы правила 24 — каждый одно дело, шаг наказа. В порядке таблицы: в нём их и показывают, чтобы место карточки не подсказывало выбор.
 */
enum IdeaKind: string
{
    case Hunt = 'промысел';
    case Sell = 'продать';
    case Ask = 'расспросить';
    case SeekCapital = 'поиск';
    case MarketPost = 'застава';
    case RoadAmbush = 'засада';
    case CapitalPost = 'пост';
    case Siege = 'осада';
    case Take = 'взять';
    case Hold = 'держать';
    case Hire = 'найм';
    case Rest = 'отдых';

    /** Какая выгода: из пяти замыслов показывают самые разные по ней. */
    public function profit(): string
    {
        return match ($this) {
            self::Hunt, self::Sell, self::MarketPost, self::CapitalPost => 'деньги',
            self::Ask, self::SeekCapital => 'знание',
            self::RoadAmbush, self::Hold => 'слава',
            self::Siege, self::Take => 'столица',
            self::Hire, self::Rest => 'люди',
        };
    }
}
