<?php

declare(strict_types=1);

namespace App\Timetable;

use App\Monitoring\AdminNotifier;
use App\Monitoring\CollectorHealth;
use App\Stats\StatsUpdater;

/**
 * Collects once, warns the admin if the collector has been failing for too long, and in the first run of a day
 * rebuilds trips and statistics. Shared by command and endpoint.
 */
final readonly class CollectorRun
{
    public function __construct(
        private TimetableCollector $collector,
        private CollectorHealth $health,
        private AdminNotifier $notifier,
        private StatsUpdater $stats,
    ) {}

    /**
     * @return array{
     *     results: list<array{endpoint: string, status: int, stops: int, truncated: list<string>}>,
     *     stale: bool,
     *     stats: array{trips: int, stats: int}|null,
     * }
     */
    public function run(): array
    {
        $results = $this->collector->collect();
        $stale = $this->health->isStale();
        if ($stale) {
            $this->notifier->notifyStale($this->health->lastSuccess(), $this->health->staleAfterMinutes());
        }

        return ['results' => $results, 'stale' => $stale, 'stats' => $this->stats->runIfDue()];
    }
}
