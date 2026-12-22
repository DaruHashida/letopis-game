<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

/** Главная опасность замысла (правило 24): беда на пути, раны, казна, чужие, цена, голод, соперники, сила. */
enum Risk: string
{
    case Danger = 'беда на пути';
    case Wounded = 'раненые';
    case OneEvening = 'казны на вечер';
    case NoPay = 'платить нечем';
    case Others = 'чужие рядом';
    case Cheap = 'цену сбили';
    case Hunger = 'голод в городе';
    case Rivals = 'ищут и другие';
    case Stronger = 'их больше';
    case StrongerAmbush = 'их больше, но засада';
    case Even = 'вровень';
    case Weaker = 'их меньше';
    case WeakerFirm = 'их меньше, но твёрдо';
    case Walls = 'стены';
    case Small = 'риск малый';
}
