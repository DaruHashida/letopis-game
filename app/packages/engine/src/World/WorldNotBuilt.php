<?php

declare(strict_types=1);

namespace Poka\Engine\World;

/**
 * Карта не сложилась: не хватило места стартам или столице либо до неё нет пути.
 */
final class WorldNotBuilt extends \RuntimeException
{
}
