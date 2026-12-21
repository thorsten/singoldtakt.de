<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Stop;
use App\Entity\TrainStat;
use App\Repository\StopRepository;
use App\Repository\TrainStatRepository;
use App\Stats\Direction;
use App\Stats\StatsView;
use App\Stats\TrainMatcher;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The next departures with their live status and, next to it, how often the same train had a problem so far.
 */
#[Cache(maxage: 60, public: true)]
final readonly class BoardController
{
    public function __construct(
        private StopRepository $stops,
        private TrainMatcher $matcher,
        private TrainStatRepository $stats,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        #[Autowire('%app.timezone%')]
        private string $timezone,
        #[Autowire('%app.board.hours_ahead%')]
        private int $hoursAhead,
        #[Autowire('%app.board.limit%')]
        private int $limit,
        #[Autowire('%app.stats.min_trips%')]
        private int $minTrips,
    ) {}

    #[Route('/api/board', name: 'api_board', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $now = $this->clock->now();
        $until = $now->modify(sprintf('+%d hours', $this->hoursAhead));
        $departures = $this->stops->upcomingDepartures($this->eva, $now, $until, $this->limit);
        $overall = [];
        foreach ($this->stats->allTrains() as $stat) {
            $overall[$stat->train->id ?? 0] = $stat;
        }

        return new JsonResponse([
            'generatedAt' => $now->format(DateTimeInterface::ATOM),
            'minTrips' => $this->minTrips,
            'departures' => array_map(fn(Stop $stop): array => $this->departure($stop, $overall), $departures),
        ]);
    }

    /**
     * @param array<int, TrainStat> $overall by train id
     *
     * @return array<string, mixed>
     */
    private function departure(Stop $stop, array $overall): array
    {
        $planned = $stop->depPlanned ?? throw new \LogicException('Departure without planned time.');
        $localTime = $planned->setTimezone(new DateTimeZone($this->timezone))->format('H:i');
        $train = $this->matcher->find(
            $stop->trainType ?? '?',
            $stop->destination,
            $localTime,
            null === $stop->trainNumber ? [] : [$stop->trainNumber],
        );
        $stat = null === $train ? null : $overall[$train->id ?? 0] ?? null;
        $history =
            null !== $stat && $stat->trips >= $this->minTrips && null !== $train
                ? StatsView::train($train) + StatsView::stat($stat)
                : null;

        return [
            'time' => $localTime,
            'planned' => $planned->format(DateTimeInterface::ATOM),
            'expected' => $stop->depChanged?->format(DateTimeInterface::ATOM),
            'delayMin' => null === $stop->depChanged
                ? null
                : intdiv($stop->depChanged->getTimestamp(), 60) - intdiv($planned->getTimestamp(), 60),
            'timeType' => $stop->depTimeType,
            'canceled' => 'c' === $stop->depStatus,
            'platform' => $stop->platformPlanned,
            'platformChanged' =>
                null !== $stop->platformChanged && $stop->platformChanged !== $stop->platformPlanned
                    ? $stop->platformChanged
                    : null,
            'type' => $stop->trainType,
            'number' => $stop->trainNumber,
            'line' => $stop->line,
            'destination' => $stop->destination,
            'direction' => Direction::of($stop->destination),
            'history' => $history,
        ];
    }
}
