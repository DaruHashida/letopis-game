<?php

declare(strict_types=1);

namespace Poka\Engine\Bot;

use Poka\Engine\Bot\Style\Besieger;
use Poka\Engine\Bot\Style\Householder;
use Poka\Engine\Bot\Style\Hunter;
use Poka\Engine\Bot\Style\Patient;
use Poka\Engine\Bot\Style\Publican;
use Poka\Engine\Bot\Style\Raider;
use Poka\Engine\Bot\Style\RandomStyle;
use Poka\Engine\Bot\Style\Trailblazer;

/**
 * Стили ботов по имени.
 */
final class BotStyles
{
    /** @return non-empty-list<BotStyle> восемь стилей в порядке правила 23 */
    public static function all(): array
    {
        $kit = new BotKit();

        return [
            new Householder($kit),
            new Trailblazer($kit),
            new Besieger($kit),
            new Raider($kit),
            new Publican($kit),
            new Hunter($kit),
            new Patient($kit),
            new RandomStyle(),
        ];
    }

    public static function byName(string $name): BotStyle
    {
        foreach (self::all() as $style) {
            if ($style->name() === $name) {
                return $style;
            }
        }
        throw new \InvalidArgumentException(\sprintf('Нет стиля «%s».', $name));
    }
}
