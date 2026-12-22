<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Chronicle\PhraseBook;
use App\Chronicle\Words;
use Poka\Engine\Geometry\Side;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\TargetKind;

/** Разведать в сторону света. */
final readonly class SideStage implements Stage
{
    public const NAME = 'side';

    public function screen(DialogContext $c): Screen
    {
        $buttons = array_map(static fn (Side $side): array => [Words::cap(PhraseBook::ON8[$side->word()]), 'sd:'.$side->value], Side::cases());

        return new Screen('В какую сторону разведать?', [...array_chunk($buttons, 2), [['Назад', 'b']]]);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        if ('b' === $code) {
            return PlaceStage::NAME;
        }
        $side = str_starts_with($code, 'sd:') ? Side::tryFrom((int) substr($code, 3)) : null;
        if (null === $side) {
            return null;
        }
        $c->draft->setWip(['to' => TargetKind::Side->value, 'side' => $side->value, 'do' => Action::Explore->value]);

        return DeadlineStage::NAME;
    }
}
