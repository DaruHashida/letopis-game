<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

/** Главная выгода замысла — какими словами её скажет воевода (правило 24). */
enum Gain: string
{
    case HireOne = 'хватит нанять одного';
    case HireTwo = 'хватит на двоих';
    case Treasury = 'казна наполнится';
    case Glory = 'слава будет';
    case GloryBig = 'слава большая';
    case Capital = 'столица';
    case Words = 'старики скажут';
    case People = 'будет кем воевать';
    case Health = 'раненые встанут на ноги';
}
