<?php

declare(strict_types=1);

namespace App\Archive;

use App\Stats\StatsUpdater;

/**
 * Imports one archive export and rebuilds trips and statistics for the days it covers. Shared by endpoint and command.
 */
final readonly class ArchiveImportRun
{
    public function __construct(
        private ArchiveImporter $importer,
        private StatsUpdater $stats,
    ) {}

    /**
     * @param array<array-key, mixed> $payload
     *
     * @return array{result: ImportResult, trips: int}
     */
    public function run(array $payload): array
    {
        $result = $this->importer->import($payload);
        // Rows of the hub alone (Augsburg Hbf) leave firstPlanned empty: they feed no trip, nothing to rebuild
        if (!$result->isSuccess() || null === $result->firstPlanned || null === $result->lastPlanned) {
            return ['result' => $result, 'trips' => 0];
        }
        // The builder rounds both ends down to local midnight, so the day of the last row needs the extra day
        $rebuilt = $this->stats->rebuildDays($result->firstPlanned, $result->lastPlanned->modify('+1 day'));

        return ['result' => $result, 'trips' => $rebuilt['trips']];
    }
}
