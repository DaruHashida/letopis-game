<?php

declare(strict_types=1);

namespace Poka\Engine\Order;

/** Чем кончился шаг, когда дружина перешла дальше. */
enum StepStatus
{
    /** Срок вышел, а сделать не успели. */
    case Expired;
    case Done;
    /** «Не вышло»: шагу нечего делать. */
    case Stuck;
}
