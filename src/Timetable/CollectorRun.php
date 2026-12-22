<?php

declare(strict_types=1);

namespace App\Timetable;

use App\Monitoring\AdminNotifier;
use App\Monitoring\CollectorHealth;
use App\Monitoring\RawChangePruner;
use App\Stats\StatsUpdater;

/**
 * Collects once, warns the admin if the collector has been failing for too long, and in the first run of a day
 * rebuilds trips and statistics and deletes old raw answers. Shared by command and endpoint.
 */
final readonly class CollectorRun
{
    public function __construct(
        private TimetableCollector $collector,
        private CollectorHealth $health,
        private AdminNotifier $notifier,
        private StatsUpdater $stats,
        private RawChangePruner $pruner,
    ) {}

    /**
     * @return array{
     *     results: list<array{endpoint: string, status: int, stops: int, truncated: list<string>}>,
     *     stale: bool,
     *     stats: array{trips: int, stats: int, pruned: int}|null,
     * }
     */
    public function run(): array
    {
        $results = [...$this->collector->collect(), ...$this->collector->collectHubs()];
        $stale = $this->health->isStale();
        if ($stale) {
            $this->notifier->notifyStale($this->health->lastSuccess(), $this->health->staleAfterMinutes());
        }

        $daily = $this->stats->runIfDue();
        if (null !== $daily) {
            $daily['pruned'] = $this->pruner->prune();
        }

        return ['results' => $results, 'stale' => $stale, 'stats' => $daily];
    }
}
