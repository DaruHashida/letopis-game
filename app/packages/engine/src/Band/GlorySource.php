<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

/** Откуда слава — для итога сезона и летописи. */
enum GlorySource: string
{
    case Discovery = 'открытие';
    case Victories = 'победы';
    case Taken = 'отнятая';
    case Capital = 'столица';
    case Siege = 'осада';
    case Tribute = 'дань';
    case Myt = 'мыт';

    /** Доли столицы, осады и дани копятся в одном накопителе: дружина переходит из роли в роль, дробь не теряется. */
    public function pool(): string
    {
        return self::Myt === $this ? 'мыт' : 'столица';
    }
}
