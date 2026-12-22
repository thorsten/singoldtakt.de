<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * How much buffer a train needs: percentiles of the delay of the trips that ran (nearest rank, early counts as 0) and
 * the share of all trips per delay class, cancellations as a class of their own (docs/DECISIONS.md).
 */
final readonly class DelayBuffer
{
    private const array PERCENTILES = ['p50' => 50, 'p80' => 80, 'p90' => 90];

    /** Class => highest delay in minutes it holds; null for no limit */
    private const array CLASSES = ['punctual' => 5, '6-10' => 10, '11-15' => 15, '16-30' => 30, '31+' => null];

    public function __construct(
        private Connection $connection,
        #[Autowire('%app.stats.min_trips%')]
        private int $minTrips,
    ) {}

    /**
     * @return array{
     *     running: int,
     *     canceled: int,
     *     minTrips: int,
     *     percentiles: array<string, int>|null,
     *     classes: list<array{class: string, trips: int, rate: ?float}>,
     * }
     */
    public function of(Train $train): array
    {
        $delays = [];
        $canceled = 0;
        foreach ($this->connection->fetchAllAssociative('SELECT delay_min, canceled FROM trips WHERE train_id = :train', [
            'train' => $train->id,
        ]) as $row) {
            if (1 === (int) $row['canceled']) {
                ++$canceled;

                continue;
            }
            $delays[] = max(0, (int) $row['delay_min']);
        }
        sort($delays);
        $running = count($delays);

        return [
            'running' => $running,
            'canceled' => $canceled,
            'minTrips' => $this->minTrips,
            'percentiles' => [] === $delays || $running < $this->minTrips ? null : self::percentiles($delays),
            'classes' => self::classes($delays, $canceled),
        ];
    }

    /**
     * @param non-empty-list<int> $delays sorted
     *
     * @return array<string, int>
     */
    private static function percentiles(array $delays): array
    {
        $count = count($delays);
        $values = [];
        foreach (self::PERCENTILES as $name => $percent) {
            $values[$name] = $delays[max(0, (int) ceil(($percent * $count) / 100) - 1)];
        }

        return $values;
    }

    /**
     * @param list<int> $delays
     *
     * @return list<array{class: string, trips: int, rate: ?float}>
     */
    private static function classes(array $delays, int $canceled): array
    {
        $counts = array_fill_keys(array_keys(self::CLASSES), 0);
        foreach ($delays as $delay) {
            foreach (self::CLASSES as $class => $limit) {
                if (null !== $limit && $delay > $limit) {
                    continue;
                }
                ++$counts[$class];

                break;
            }
        }
        $counts['canceled'] = $canceled;
        $total = count($delays) + $canceled;
        $classes = [];
        foreach ($counts as $class => $trips) {
            $classes[] = ['class' => $class, 'trips' => $trips, 'rate' => StatsView::rate($trips, $total)];
        }

        return $classes;
    }
}
