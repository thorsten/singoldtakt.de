<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Timetable\CollectorRun;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Called by the all-inkl cronjob every few minutes: /api/internal/cron/timetable?token=<CRON_TOKEN>
 */
final readonly class TimetableCronController
{
    public function __construct(
        private CollectorRun $run,
    ) {}

    #[Route('/api/internal/cron/timetable', name: 'internal_cron_timetable', methods: ['GET', 'POST'])]
    public function __invoke(): JsonResponse
    {
        $result = $this->run->run();

        return new JsonResponse(['status' => $result['stale'] ? 'stale' : 'ok'] + $result);
    }
}
