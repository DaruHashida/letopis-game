<?php

declare(strict_types=1);

namespace App\Telegram;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Звено цепочки обязанностей: берёт сообщение на себя или пропускает дальше.
 */
#[AutoconfigureTag]
interface UpdateHandler
{
    /**
     * @return bool true — сообщение разобрано, дальше по цепочке не идёт
     *
     * @throws BotApiException
     */
    public function handle(IncomingMessage $message): bool;
}
