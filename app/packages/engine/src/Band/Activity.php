<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

use Poka\Engine\Rules\Life\WipeReason;

/**
 * Чем дружина занята — для летописи, а четыре занятия меняют и правила: лагерь, лечение, осада и застава.
 */
enum Activity: string
{
    case Standing = 'стоит';
    case Camping = 'стоит лагерем';
    case Healing = 'лечится';
    case Hunting = 'промышляет';
    case BigGame = 'охотится на зверя';
    case Selling = 'продаёт меха';
    case Hiring = 'нанимает';
    case Asking = 'расспрашивает';
    case InAmbush = 'в засаде';
    case TollPost = 'берёт пошлину';
    case Waiting = 'ждёт';
    case Holding = 'держит столицу';
    case Occupying = 'занимает столицу';
    case Sieging = 'осаждает столицу';
    case BuildingWalls = 'укрепляет стены';
    case Stuck = 'выбирается из беды';
    case Retreating = 'отступает';
    case Fleeing = 'уходит';
    case LeavingCity = 'уходит из города';
    case Exploring = 'разведывает';
    case FollowingOrder = 'идёт по наказу';
    case ToForest = 'идёт к лесу';
    case ToHealing = 'идёт лечиться';
    case ToHiring = 'идёт нанимать людей';
    case ToCapital = 'идёт к столице';
    case ToStorm = 'идёт на штурм';
    case FromWalls = 'отходит от стен';
    case ToSiege = 'идёт осаждать столицу';
    case AlongRoad = 'идёт по старой дороге';
    case ToRoad = 'идёт к старой дороге';
    case Beaten = 'разбита';
    case FellApart = 'распалась';
    case DiedOut = 'вымерла';
    case Out = 'выбыла';

    public static function wiped(WipeReason $why): self
    {
        return match ($why) {
            WipeReason::Beaten => self::Beaten,
            WipeReason::FellApart => self::FellApart,
            WipeReason::DiedOut => self::DiedOut,
        };
    }
}
