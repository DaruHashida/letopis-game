<?php

declare(strict_types=1);

namespace App\Outbox;

/** Отправить строку outbox_message. Кладётся после коммита, в котором строку записали. */
final readonly class SendTelegram
{
    public function __construct(public int $outboxId)
    {
    }
}
