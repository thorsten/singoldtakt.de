<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use App\Entity\TrainStat;
use App\Repository\TrainStatRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Trains that still run and have enough trips, worst problem rate first (ties: more trips, then earlier time).
 */
final readonly class Ranking
{
    public function __construct(
        private TrainStatRepository $stats,
        private ClockInterface $clock,
        #[Autowire('%app.stats.min_trips%')]
        public int $minTrips,
        #[Autowire('%app.stats.active_days%')]
        private int $activeDays,
    ) {}

    /**
     * @param string $direction augsburg, sued or '' for both
     *
     * @return list<array{train: Train, stat: TrainStat}>
     */
    public function rows(string $direction = ''): array
    {
        $activeSince = $this->clock->now()->modify(sprintf('-%d days', $this->activeDays));
        $rows = [];
        foreach ($this->stats->allTrains() as $stat) {
            $train = $stat->train;
            if (
                null === $train
                || $stat->trips < $this->minTrips
                || $train->lastSeen < $activeSince
                || '' !== $direction && Direction::of($train->destination) !== $direction
            ) {
                continue;
            }
            $rows[] = ['train' => $train, 'stat' => $stat];
        }
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                [$b['stat']->problems * $a['stat']->trips, $b['stat']->trips, $a['train']->localTime] <=> [
                    $a['stat']->problems * $b['stat']->trips,
                    $a['stat']->trips,
                    $b['train']->localTime,
                ]
            ),
        );

        return $rows;
    }

    /**
     * @param array{train: Train, stat: TrainStat} $row
     *
     * @return array<string, mixed>
     */
    public static function view(array $row): array
    {
        return ['train' => StatsView::train($row['train'])] + StatsView::stat($row['stat']);
    }
}
