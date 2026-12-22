<?php

declare(strict_types=1);

namespace App\Season;

use App\Chronicle\Entry;
use App\Chronicle\History;
use Doctrine\DBAL\Connection;
use Poka\Engine\Band\Activity;
use Poka\Engine\Decision\Motive;
use Poka\Engine\Engine\BandTrace;
use Poka\Engine\Engine\Game;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Geometry\Side;

/**
 * События и журнал тиков сезона из базы — для летописи. Читает строки напрямую: за сезон их десятки тысяч,
 * сущности Doctrine для них не нужны.
 */
final readonly class HistoryRepository
{
    public function __construct(private Connection $db)
    {
    }

    /** История к часу выпуска $tick: всё, что записано до него. */
    public function at(Game $game, int $seasonId, int $tick): History
    {
        $entries = [];
        foreach ($this->db->iterateAssociative('SELECT tick, type, data FROM game_event WHERE game_id = ? AND tick < ? ORDER BY id', [$seasonId, $tick]) as $row) {
            $data = json_decode((string) $row['data'], true, flags: \JSON_THROW_ON_ERROR);
            $entries[] = new Entry((int) $row['tick'], (string) $row['type'], \is_array($data) ? $data : []);
        }
        $trace = [];
        foreach ($this->db->iterateAssociative('SELECT * FROM band_trace WHERE game_id = ? AND tick < ? ORDER BY tick, band_number', [$seasonId, $tick]) as $row) {
            $names = json_decode((string) $row['names'], true, flags: \JSON_THROW_ON_ERROR);
            $trace[] = new BandTrace(
                (int) $row['tick'],
                (int) $row['band_number'],
                Activity::from((string) $row['activity']),
                null === $row['scouting'] ? null : Side::from((int) $row['scouting']),
                new Cell((int) $row['x'], (int) $row['y']),
                \is_array($names) ? array_values(array_map(strval(...), $names)) : [],
                (bool) $row['holds'],
                (bool) $row['quiet'],
                null === $row['motive'] ? null : Motive::from((string) $row['motive']),
                null === $row['step'] ? null : (int) $row['step'],
            );
        }

        return History::forRelease($game, $tick, $entries, $trace);
    }
}
