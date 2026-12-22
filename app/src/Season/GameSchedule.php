<?php

declare(strict_types=1);

namespace App\Season;

use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/** Расписание: раз в несколько секунд проверить, каким сезонам пора делать тик. Читает воркер: messenger:consume scheduler_game. */
#[AsSchedule('game')]
final readonly class GameSchedule implements ScheduleProviderInterface
{
    private const EVERY = '5 seconds';

    public function getSchedule(): Schedule
    {
        return (new Schedule())->add(RecurringMessage::every(self::EVERY, new AdvanceDueGames()));
    }
}
