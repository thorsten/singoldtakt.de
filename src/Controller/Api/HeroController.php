<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Repository\TripRecordRepository;
use App\Stats\DayPeriod;
use App\Stats\HeroFigures;
use App\Stats\Ranking;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Figures for the head of the start page, for every time of day and which one is now. Only the numbers: headline and
 * text are templates with thresholds in the frontend (docs/PLAN.md phase 4).
 */
#[Cache(maxage: 300, public: true)]
final readonly class HeroController
{
    public function __construct(
        private Ranking $ranking,
        private HeroFigures $figures,
        private TripRecordRepository $trips,
        private ClockInterface $clock,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {}

    #[Route('/api/hero', name: 'api_hero', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $rows = $this->ranking->rows();
        $hour = (int) $this->clock->now()->setTimezone(new DateTimeZone($this->timezone))->format('G');

        return new JsonResponse([
            'period' => $this->trips->period(),
            'minTrips' => $this->ranking->minTrips,
            'current' => DayPeriod::of($hour),
            'periods' => [
                'morning' => DayPeriod::range('morning') + $this->figures->morning($rows),
                'midday' => DayPeriod::range('midday') + $this->figures->midday(),
                'evening' => DayPeriod::range('evening') + $this->figures->evening($rows),
                'night' => DayPeriod::range('night') + $this->figures->night($rows),
            ],
        ]);
    }
}
