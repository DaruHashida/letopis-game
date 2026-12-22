<?php

declare(strict_types=1);

// Летопись PHP для сверки с прототипом: php dump.php СИД — сам дамп, php dump.php ОТ ДО — хеши.

use App\Tests\Chronicle\ChronicleDump;

require dirname(__DIR__, 2).'/vendor/autoload.php';

if (2 === $argc) {
    echo ChronicleDump::ofSeed((int) $argv[1]);
    exit;
}
for ($seed = (int) $argv[1]; $seed <= (int) $argv[2]; ++$seed) {
    echo $seed, ' ', hash('sha256', ChronicleDump::ofSeed($seed)), "\n";
}
