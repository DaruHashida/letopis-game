<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Наказ принят: вступит в силу в ближние 21:00, до тех пор его можно поправить. */
final readonly class ConfirmedStage implements Stage
{
    public const NAME = 'confirmed';

    public function screen(DialogContext $c): Screen
    {
        return new Screen("Наказ принят, вступит в силу в 21:00.\n".$c->orderText(), [[['Править', 'edit']]]);
    }

    public function press(DialogContext $c, string $code): ?string
    {
        return 'edit' === $code ? MenuStage::NAME : null;
    }
}
