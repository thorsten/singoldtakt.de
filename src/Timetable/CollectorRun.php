<?php

declare(strict_types=1);

namespace App\Timetable;

use App\Monitoring\AdminNotifier;
use App\Monitoring\CollectorHealth;

/**
 * Collects once and warns the admin if the collector has been failing for too long. Shared by command and endpoint.
 */
final readonly class CollectorRun
{
    public function __construct(
        private TimetableCollector $collector,
        private CollectorHealth $health,
        private AdminNotifier $notifier,
    ) {}

    /**
     * @return array{results: list<array{endpoint: string, status: int, stops: int, truncated: list<string>}>, stale: bool}
     */
    public function run(): array
    {
        $results = $this->collector->collect();
        $stale = $this->health->isStale();
        if ($stale) {
            $this->notifier->notifyStale($this->health->lastSuccess(), $this->health->staleAfterMinutes());
        }

        return ['results' => $results, 'stale' => $stale];
    }
}
