<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Train;
use App\Entity\TrainStat;
use App\Repository\TrainRepository;
use App\Repository\TrainStatRepository;
use App\Repository\TripRecordRepository;
use App\Stats\DelayBuffer;
use App\Stats\Direction;
use App\Stats\Ranking;
use App\Stats\StatsView;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Read-only statistics from train_stats and trips. Every answer names the period its rates refer to.
 */
#[Cache(maxage: 300, public: true)]
final readonly class StatsController
{
    private const int RECENT_TRIPS = 20;

    public function __construct(
        private TrainStatRepository $stats,
        private TrainRepository $trains,
        private TripRecordRepository $trips,
        private Ranking $ranking,
        private DelayBuffer $buffer,
    ) {}

    /**
     * Trains with the highest problem rate. ?direction=augsburg|sued, ?limit (1–50, default 10). Only trains with
     * enough trips that still run.
     */
    #[Route('/api/ranking', name: 'api_ranking', methods: ['GET'])]
    public function ranking(Request $request): JsonResponse
    {
        $limit = max(1, min(50, $request->query->getInt('limit', 10)));
        $rows = $this->ranking->rows($request->query->getString('direction'));

        return new JsonResponse([
            'period' => $this->trips->period(),
            'minTrips' => $this->ranking->minTrips,
            'trains' => array_map(Ranking::view(...), array_slice($rows, 0, $limit)),
        ]);
    }

    /**
     * Train types per direction.
     */
    #[Route('/api/compare', name: 'api_compare', methods: ['GET'])]
    public function compare(): JsonResponse
    {
        $directions = [];
        foreach ([Direction::AUGSBURG, Direction::SOUTH] as $direction) {
            $directions[$direction] = array_map(
                static fn(TrainStat $stat): array => ['type' => $stat->bucket] + StatsView::stat($stat),
                $this->stats->station('type_' . $direction),
            );
        }

        return new JsonResponse(['period' => $this->trips->period(), 'directions' => $directions]);
    }

    #[Route('/api/station/months', name: 'api_station_months', methods: ['GET'])]
    public function months(): JsonResponse
    {
        return $this->station('month', 'month');
    }

    #[Route('/api/station/hours', name: 'api_station_hours', methods: ['GET'])]
    public function hours(): JsonResponse
    {
        return $this->station('hour', 'hour');
    }

    #[Route('/api/trains/{id}', name: 'api_train', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function train(int $id): JsonResponse
    {
        $train = $this->trains->find($id);
        if (!$train instanceof Train) {
            return new JsonResponse(['message' => 'Unknown train.'], 404);
        }
        $all = $this->stats->ofTrain($train, 'all')[0] ?? null;

        return new JsonResponse([
            'period' => $this->trips->period(),
            'train' => StatsView::train($train) + ['numbers' => $train->numbers],
            'total' => StatsView::stat($all),
            'weekdays' => array_map(
                static fn(TrainStat $stat): array => ['weekday' => (int) $stat->bucket] + StatsView::stat($stat),
                $this->stats->ofTrain($train, 'weekday'),
            ),
            'months' => array_map(
                static fn(TrainStat $stat): array => ['month' => $stat->bucket] + StatsView::stat($stat),
                $this->stats->ofTrain($train, 'month'),
            ),
            'recent' => array_map(
                static fn($trip): array => [
                    'date' => $trip->localDate->format('Y-m-d'),
                    'planned' => $trip->planned->format(DateTimeInterface::ATOM),
                    'delayMin' => $trip->delayMin,
                    'canceled' => $trip->canceled,
                    'problem' => $trip->problem,
                    'parts' => $trip->parts,
                    'source' => $trip->source,
                ],
                $this->trips->latestOf($train, self::RECENT_TRIPS),
            ),
            'buffer' => $this->buffer->of($train),
        ]);
    }

    private function station(string $dimension, string $key): JsonResponse
    {
        $rows = array_map(
            static fn(TrainStat $stat): array => (
                [$key => 'hour' === $key ? (int) $stat->bucket : $stat->bucket] + StatsView::stat($stat)
            ),
            $this->stats->station($dimension),
        );
        if ('hour' === $key) {
            usort($rows, static fn(array $a, array $b): int => $a['hour'] <=> $b['hour']);
        }

        return new JsonResponse([
            'period' => $this->trips->period(),
            'total' => StatsView::stat($this->stats->station('all')[0] ?? null),
            'rows' => $rows,
        ]);
    }
}
