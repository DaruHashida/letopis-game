<?php

declare(strict_types=1);

// Дамп PHP-движка для сверки с прототипом: php dump.php world|bands|paths|walk|season|boty ОТ ДО — хеши, с одним сидом — сам дамп.

use Poka\Engine\Tests\Prototype\BandsDump;
use Poka\Engine\Tests\Prototype\PathsDump;
use Poka\Engine\Tests\Prototype\SeasonDump;
use Poka\Engine\Tests\Prototype\WalkDump;
use Poka\Engine\Tests\Prototype\WorldDump;

require dirname(__DIR__, 4).'/vendor/autoload.php';

$dump = match ($argv[1]) {
    'world' => WorldDump::ofSeed(...),
    'bands' => BandsDump::ofSeed(...),
    'paths' => PathsDump::ofSeed(...),
    'walk' => WalkDump::ofSeed(...),
    'season' => SeasonDump::ofSeed(...),
    'boty' => SeasonDump::withBots(...),
    default => throw new InvalidArgumentException("Нет такого дампа: {$argv[1]}."),
};
if (3 === $argc) {
    echo $dump((int) $argv[2]);
    exit;
}
for ($seed = (int) $argv[2]; $seed <= (int) $argv[3]; ++$seed) {
    echo $seed, ' ', hash('sha256', $dump($seed)), "\n";
}
