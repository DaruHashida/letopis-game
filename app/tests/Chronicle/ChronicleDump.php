<?php

declare(strict_types=1);

namespace App\Tests\Chronicle;

use App\Chronicle\Chronicle;
use App\Chronicle\ChronicleState;
use App\Chronicle\Entry;
use App\Chronicle\History;
use App\Season\SeasonSetup;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Tests\Prototype\PythonJson;

/**
 * Летопись сезона с ботами — то же, что dump_letopis.py: в каждый час выпуска выпуск канала и донесения по порядку дружин.
 */
final class ChronicleDump
{
    public static function ofSeed(int $seed): string
    {
        $out = '';
        foreach (self::releases($seed) as $tick => $release) {
            $out .= PythonJson::encode(['выпуск', $tick, ['t' => $tick] + $release['edition']])."\n";
            foreach ($release['reports'] as $bandId => $report) {
                $out .= PythonJson::encode(['донесение', $tick, $bandId, ['t' => $tick] + $report])."\n";
            }
        }

        return $out;
    }

    /**
     * Выпуски сезона по порядку. Состояние летописи между выпусками проходит через JSON — как в базе.
     *
     * @return \Generator<int, array{edition: array{title: string, news: list<string>, roads: list<string>, market: list<string>, rumors: list<string>, summary: list<string>}, reports: array<int, array{title: string, story: list<string>, people: list<string>, info: list<string>, sketch: ?array{rows: list<string>, legend: string, names: list<string>}}>}>
     */
    public static function releases(int $seed): \Generator
    {
        $game = SeasonSetup::build(new Balance(), $seed, SeasonSetup::bots($seed));
        $state = SeasonSetup::chronicle($seed)->toArray();
        $entries = [];
        $trace = [];
        for ($tick = 1; $tick < $game->balance()->seasonTicks(); ++$tick) {
            if (null === Chronicle::releaseHour($tick)) {
                continue;
            }
            foreach ($game->advanceTo($tick) as $event) {
                $entries[] = Entry::of($event);
            }
            array_push($trace, ...$game->drainTrace());
            $chronicle = ChronicleState::fromArray(json_decode(json_encode($state, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));
            yield $tick => (new Chronicle($game, History::forRelease($game, $tick, $entries, $trace), $chronicle))->release($tick);
            $state = $chronicle->toArray();
        }
    }
}
