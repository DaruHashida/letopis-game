<?php

declare(strict_types=1);

namespace Poka\Engine\Band;

use Poka\Engine\Random\RandomSource;

/**
 * Откуда берутся люди: имена не повторяются, пока список не кончится.
 */
final class Newcomers
{
    private const NAMES = [
        'Ратша', 'Нечай', 'Будимир', 'Вышата', 'Истома', 'Третьяк', 'Первуша', 'Беляй', 'Чурила', 'Ставр',
        'Козьма', 'Фома', 'Савва', 'Онфим', 'Гордей', 'Влас', 'Мирон', 'Еремей', 'Дорофей', 'Нежата', 'Путята',
        'Добрило', 'Сбыслав', 'Ефрем', 'Харитон', 'Агафон', 'Пимен', 'Микула', 'Твердята', 'Остромир', 'Гаврила',
        'Лазарь', 'Прохор', 'Демид', 'Ермола', 'Захар', 'Кондрат', 'Мокей', 'Назар', 'Ослябя', 'Пересвет', 'Радим',
        'Семён', 'Терентий', 'Ульян', 'Филат', 'Хотен', 'Шумила', 'Якун',
    ];

    private const TRAITS = [
        'ворчун', 'балагур', 'молчун', 'бывший лодочник', 'охотник', 'хромой', 'рыжий', 'самый старый',
        'совсем мальчишка', 'набожный', 'жадный до добычи', 'осторожный', 'горячий', 'знахарь', 'кузнец',
        'грамотный',
    ];

    /** @var array<string, true> */
    private array $usedNames = [];

    public function __construct(private readonly RandomSource $random)
    {
    }

    public function next(): Person
    {
        $free = array_values(array_filter(self::NAMES, fn (string $name): bool => !isset($this->usedNames[$name])));
        $name = $this->random->pick([] === $free ? self::NAMES : $free);
        $this->usedNames[$name] = true;

        return new Person($name, $this->random->pick(self::TRAITS));
    }
}
