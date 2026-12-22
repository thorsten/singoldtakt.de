<?php

declare(strict_types=1);

namespace App\Connection;

use App\Entity\ArchiveStop;
use App\Entity\Stop;

/**
 * Turns archive rows into stops the ConnectionEvaluator understands. The evaluator links a train in Schwabmünchen to
 * the same train in Augsburg by id; in the archive that is the ride (ArchiveStop::ride()), at the hub with the prefix.
 * The stops are not persisted.
 */
final class ArchiveStops
{
    /**
     * @param list<ArchiveStop> $rows
     *
     * @return list<Stop>
     */
    public static function toStops(array $rows, string $prefix = ''): array
    {
        return array_map(static fn(ArchiveStop $row): Stop => self::toStop($row, $prefix), $rows);
    }

    public static function toStop(ArchiveStop $row, string $prefix = ''): Stop
    {
        $stop = new Stop($prefix . $row->ride(), $row->eva, $row->importedAt);
        $stop->trainType = $row->trainType;
        $stop->trainNumber = $row->trainNumber;
        $stop->line = $row->line;
        $stop->origin = $row->origin;
        $stop->destination = $row->destination;
        $stop->arrPlanned = $row->arrPlanned;
        $stop->arrChanged = $row->arrChanged;
        $stop->arrStatus = $row->arrCanceled ? 'c' : null;
        $stop->depPlanned = $row->depPlanned;
        $stop->depChanged = $row->depChanged;
        $stop->depStatus = $row->depCanceled ? 'c' : null;

        return $stop;
    }
}
