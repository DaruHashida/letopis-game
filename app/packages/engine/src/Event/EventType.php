<?php

declare(strict_types=1);

namespace Poka\Engine\Event;

enum EventType: string
{
    case DangerHit = 'danger';
    case Deserted = 'desert';
    case Entered = 'enter';
    case Out = 'out';
    case Respawned = 'respawn';
    case Wiped = 'wiped';
    case StepChanged = 'step';
    case ShySkipped = 'shy_skip';
    case NoHire = 'no_hire';
    case EmptyWood = 'empty_wood';
    case Hunted = 'hunt';
    case BeastAttacked = 'beast';
    case Sold = 'sell';
    case Hired = 'hire';
    case Asked = 'ask';
    case CapitalFound = 'found';
    case Announced = 'announce';
    case HintSpoken = 'hint';
    case Met = 'meet';
    case Escaped = 'escaped';
    case TollPaid = 'toll';
    case TollRefused = 'toll_refused';
    case BattleFought = 'battle';
    case CapitalTaken = 'capital_taken';
    case Starved = 'starved';
    case LeftCity = 'left_city';
    case TynBuilt = 'tyn';
    case BlockadeChanged = 'blockade';
    case Intercepted = 'intercept';
    case WallsBurned = 'walls_burned';
    case WallsRaised = 'walls';
    case MytDay = 'myt_day';
}
