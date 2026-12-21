<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;

/**
 * «Куда» шага: вид и, смотря по виду, клетка или сторона света.
 */
final readonly class StepTarget
{
    private function __construct(
        public TargetKind $kind,
        public ?Cell $cell = null,
        public ?Side $side = null,
    ) {
    }

    public static function place(Cell $cell): self
    {
        return new self(TargetKind::Place, $cell);
    }

    public static function here(): self
    {
        return new self(TargetKind::Here);
    }

    public static function capital(): self
    {
        return new self(TargetKind::Capital);
    }

    public static function side(Side $side): self
    {
        return new self(TargetKind::Side, side: $side);
    }

    public static function road(): self
    {
        return new self(TargetKind::Road);
    }
}
