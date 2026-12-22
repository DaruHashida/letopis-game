<?php

declare(strict_types=1);

namespace App\Order\Dialog;

/** Шаг диалога наказа («Состояние»): сам рисует экран и сам решает, куда ведёт нажатая кнопка. */
interface Stage
{
    public function screen(DialogContext $c): Screen;

    /** @return string|null следующий шаг; null — такой кнопки на этом шаге нет */
    public function press(DialogContext $c, string $code): ?string;
}
