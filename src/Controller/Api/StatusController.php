<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\FetchLog;
use App\Monitoring\CollectorHealth;
use App\Repository\ArchiveStopRepository;
use App\Repository\FetchLogRepository;
use App\Repository\TripRecordRepository;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * How healthy the data is (docs/PLAN.md phase 6): last fetch, requests per day, gaps of the collector and how far the
 * archive reaches.
 */
#[Cache(maxage: 60, public: true)]
final readonly class StatusController
{
    public function __construct(
        private CollectorHealth $health,
        private FetchLogRepository $logs,
        private ArchiveStopRepository $archive,
        private TripRecordRepository $trips,
        private ClockInterface $clock,
        #[Autowire('%app.timezone%')]
        private string $timezone,
        #[Autowire('%app.status.days%')]
        private int $days,
        #[Autowire('%app.status.gap_minutes%')]
        private int $gapMinutes,
        #[Autowire('%app.station.eva%')]
        private string $eva,
    ) {}

    #[Route('/api/status', name: 'api_status', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $zone = new DateTimeZone($this->timezone);
        $now = $this->clock->now();
        $since = $now
            ->setTimezone($zone)
            ->setTime(0, 0)
            ->modify(sprintf('-%d days', $this->days - 1));
        $lastSuccess = $this->health->lastSuccess();
        $archiveUntil = $this->archive->latestPlanned($this->eva);

        return new JsonResponse([
            'generatedAt' => $now->format(DateTimeInterface::ATOM),
            'collector' => [
                'lastSuccess' => $lastSuccess?->format(DateTimeInterface::ATOM),
                'stale' => $this->health->isStale(),
                'staleAfterMinutes' => $this->health->staleAfterMinutes(),
            ],
            'gapMinutes' => $this->gapMinutes,
            'days' => $this->perDay($this->logs->since($since), $since, $zone),
            'gaps' => $this->gaps($this->logs->successfulBoardsSince($since), $since, $now),
            'archiveUntil' => $archiveUntil?->setTimezone($zone)->format('Y-m-d'),
            'period' => $this->trips->period(),
        ]);
    }

    /**
     * Requests per local day, newest first.
     *
     * @param list<FetchLog> $logs
     *
     * @return list<array{date: string, requests: int, ok: int, failed: int}>
     */
    private function perDay(array $logs, DateTimeImmutable $since, DateTimeZone $zone): array
    {
        $days = [];
        for ($day = 0; $day < $this->days; ++$day) {
            $date = $since->modify(sprintf('+%d days', $day))->format('Y-m-d');
            $days[$date] = ['date' => $date, 'requests' => 0, 'ok' => 0, 'failed' => 0];
        }
        foreach ($logs as $log) {
            $date = $log->fetchedAt->setTimezone($zone)->format('Y-m-d');
            if (!array_key_exists($date, $days)) {
                continue;
            }
            ++$days[$date]['requests'];
            200 === $log->httpStatus ? ++$days[$date]['ok'] : ++$days[$date]['failed'];
        }

        return array_reverse(array_values($days));
    }

    /**
     * Stretches without a successful departure board longer than gapMinutes, newest first. Before the first fetch
     * there is no gap: the collector simply did not run yet.
     *
     * @param list<DateTimeImmutable> $times oldest first
     *
     * @return list<array{from: string, until: ?string, minutes: int}>
     */
    private function gaps(array $times, DateTimeImmutable $since, DateTimeImmutable $now): array
    {
        $gaps = [];
        $ends = [...$times, null];
        for ($index = 1, $count = count($ends); $index < $count; ++$index) {
            $start = $ends[$index - 1];
            if (null === $start || $start < $since) {
                continue;
            }
            $time = $ends[$index];
            $minutes = intdiv(($time ?? $now)->getTimestamp() - $start->getTimestamp(), 60);
            if ($minutes > $this->gapMinutes) {
                $gaps[] = [
                    'from' => $start->format(DateTimeInterface::ATOM),
                    'until' => $time?->format(DateTimeInterface::ATOM),
                    'minutes' => $minutes,
                ];
            }
        }

        return array_reverse($gaps);
    }
}
