<?php

declare(strict_types=1);

namespace App\Stats;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps trips and train_stats up to date: once a day in the first cron run after midnight (yesterday and the day
 * before, the collector may still have added to them), after every archive import for the days it brought, and on
 * demand for whole months.
 */
final readonly class StatsUpdater
{
    private const string LAST_RUN = 'stats-updater-day';

    private DateTimeZone $zone;

    public function __construct(
        private TripBuilder $builder,
        private StatsAggregator $aggregator,
        private ClockInterface $clock,
        #[Autowire(service: 'cache.monitoring')]
        private CacheItemPoolInterface $cache,
        #[Autowire('%app.timezone%')]
        string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    /**
     * Runs once per local day; null if it already ran today.
     *
     * @return array{trips: int, stats: int}|null
     */
    public function runIfDue(): ?array
    {
        $today = $this->clock->now()->setTimezone($this->zone)->setTime(0, 0);
        $item = $this->cache->getItem(self::LAST_RUN);
        if ($item->isHit() && $item->get() === $today->format('Y-m-d')) {
            return null;
        }

        $result = $this->rebuildDays($today->modify('-2 days'), $today);
        $this->cache->save($item->set($today->format('Y-m-d')));

        return $result;
    }

    /**
     * @param DateTimeImmutable $from  first local day
     * @param DateTimeImmutable $until local day after the last one
     *
     * @return array{trips: int, stats: int}
     */
    public function rebuildDays(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $trips = $this->builder->rebuild($from, $until);

        return ['trips' => $trips, 'stats' => $this->aggregator->recompute()];
    }

    /**
     * Month by month, so the memory stays small; the statistics once at the end.
     *
     * @param DateTimeImmutable $from  first day of the first month (local)
     * @param DateTimeImmutable $until first day of the month after the last one (local)
     *
     * @return array{trips: int, stats: int}
     */
    public function rebuildMonths(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $trips = 0;
        for ($month = $from; $month < $until; $month = $month->modify('first day of next month')) {
            $trips += $this->builder->rebuild($month, min($month->modify('first day of next month'), $until));
        }

        return ['trips' => $trips, 'stats' => $this->aggregator->recompute()];
    }
}
