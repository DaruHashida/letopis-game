<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

use Poka\Engine\Engine\Balance;
use Poka\Engine\Order\Nrav;

/** Нрав → его поведение. */
final readonly class NravBehaviours
{
    private QuietNrav $quiet;
    private FirmNrav $firm;
    private BoldNrav $bold;

    public function __construct(Balance $balance, Sighting $sighting)
    {
        $this->quiet = new QuietNrav($balance, $sighting);
        $this->firm = new FirmNrav();
        $this->bold = new BoldNrav($balance, $sighting);
    }

    public function of(Nrav $nrav): NravBehaviour
    {
        return match ($nrav) {
            Nrav::Quiet => $this->quiet,
            Nrav::Firm => $this->firm,
            Nrav::Bold => $this->bold,
        };
    }
}
