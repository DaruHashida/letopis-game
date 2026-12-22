<?php

declare(strict_types=1);

namespace App\Tests\Chronicle;

use App\Chronicle\PhraseBook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class GenitiveTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        // Князья ботов — так их склонял прототип.
        $bots = [
            'Федор' => 'Федора', 'Петр' => 'Петра', 'Андрей' => 'Андрея', 'Ждан' => 'Ждана',
            'Ратмир' => 'Ратмира', 'Олег' => 'Олега', 'Глеб' => 'Глеба', 'Яромир' => 'Яромира',
            'Борис' => 'Бориса', 'Святослав' => 'Святослава', 'Игорь' => 'Игоря', 'Вадим' => 'Вадима',
            'Тихон' => 'Тихона', 'Мирон' => 'Мирона', 'Лука' => 'Луки', 'Ефим' => 'Ефима',
        ];
        // Имена, что могут выбрать игроки.
        $players = [
            'Всеволод' => 'Всеволода', 'Василий' => 'Василия', 'Никита' => 'Никиты', 'Фома' => 'Фомы',
            'Илья' => 'Ильи', 'Добрыня' => 'Добрыни', 'Павел' => 'Павла', 'Лев' => 'Льва', 'Ёж' => 'Ёжа',
        ];
        foreach ($bots + $players as $name => $genitive) {
            yield $name => [$name, $genitive];
        }
    }

    #[DataProvider('names')]
    #[TestDox('Родительный падеж: $_dataName')]
    public function testGenitive(string $name, string $genitive): void
    {
        self::assertSame($genitive, PhraseBook::genitive($name));
    }
}
