<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Nrav;

/** Как цель отвечает на нападение или требование платы. */
enum Response
{
    case Fight;
    case TryFlee;
    /** Особого ответа нет: на нападение — бой, на требование — платят. */
    case Nothing;
}
