<?php

declare(strict_types=1);

// То же, что dump_world.py, но для PHP-движка.

use Poka\Engine\Tests\Prototype\WorldDump;

require dirname(__DIR__, 4).'/vendor/autoload.php';

if (2 === $argc) {
    echo WorldDump::ofSeed((int) $argv[1]);
    exit;
}
for ($seed = (int) $argv[1]; $seed <= (int) $argv[2]; ++$seed) {
    echo $seed, ' ', hash('sha256', WorldDump::ofSeed($seed)), "\n";
}
