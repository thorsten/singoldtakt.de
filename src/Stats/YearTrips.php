<?php

declare(strict_types=1);

namespace App\Stats;

use Doctrine\DBAL\Connection;

/**
 * Counts of the trips of one calendar year (plain SQL that runs on MariaDB and SQLite), grouped like train_stats.
 */
final readonly class YearTrips
{
    private const string COUNTS =
        'COUNT(*) AS trips, COALESCE(SUM(problem), 0) AS problems, COALESCE(SUM(canceled), 0) AS canceled,'
            . ' COALESCE(SUM(CASE WHEN canceled = 0 THEN delay_min ELSE 0 END), 0) AS delay_sum,'
            . ' COALESCE(SUM(CASE WHEN canceled = 0 THEN 1 ELSE 0 END), 0) AS running';

    public function __construct(
        private Connection $connection,
    ) {}

    public function hasMonth(string $month, ?string $source = null): bool
    {
        $sql = 'SELECT 1 FROM trips WHERE local_month = :month';
        $params = ['month' => $month];
        if (null !== $source) {
            $sql .= ' AND source = :source';
            $params['source'] = $source;
        }

        return false !== $this->connection->fetchOne($sql . ' LIMIT 1', $params);
    }

    /**
     * Years with trips in January, oldest first.
     *
     * @return list<int>
     */
    public function yearsWithJanuary(): array
    {
        $years = array_map(
            intval(...),
            $this->connection->fetchFirstColumn(
                "SELECT DISTINCT SUBSTR(local_month, 1, 4) FROM trips WHERE local_month LIKE '%-01'",
            ),
        );
        sort($years);

        return $years;
    }

    /**
     * @return array{trips: int, problems: int, canceled: int, problemRate: ?float, cancelRate: ?float, avgDelay: ?float}
     */
    public function total(int $year): array
    {
        return $this->grouped($year, [], '')[0]['counts'] ?? StatsView::counts(0, 0, 0);
    }

    /**
     * @return list<array{keys: list<string>, counts: array<string, mixed>}> per month, in order
     */
    public function months(int $year): array
    {
        return $this->grouped($year, ['local_month'], 'GROUP BY local_month ORDER BY local_month');
    }

    /**
     * @return array<string, array<string, mixed>> local day (Y-m-d) => counts, only days with trips, in order
     */
    public function days(int $year): array
    {
        $days = [];
        foreach ($this->grouped($year, ['local_date'], 'GROUP BY local_date ORDER BY local_date') as $day) {
            $days[substr($day['keys'][0], 0, 10)] = $day['counts'];
        }

        return $days;
    }

    /**
     * @return array<int, array{trips: int, problems: int, canceled: int, problemRate: ?float, cancelRate: ?float, avgDelay: ?float}>
     *         train id => counts, only trains with enough trips
     */
    public function trains(int $year, int $minTrips): array
    {
        $trains = [];
        $tail = sprintf('GROUP BY train_id HAVING COUNT(*) >= %d', $minTrips);
        foreach ($this->grouped($year, ['train_id'], $tail) as $train) {
            $trains[(int) $train['keys'][0]] = $train['counts'];
        }

        return $trains;
    }

    /**
     * @return array<string, list<array<string, mixed>>> direction => train types, like /api/compare
     */
    public function compare(int $year): array
    {
        $directions = [Direction::AUGSBURG => [], Direction::SOUTH => []];
        $rows = $this->grouped(
            $year,
            ['direction', 'train_type'],
            'GROUP BY direction, train_type ORDER BY direction, train_type',
        );
        foreach ($rows as $row) {
            [$direction, $type] = $row['keys'];
            $directions[$direction][] = ['type' => $type] + $row['counts'];
        }

        return $directions;
    }

    /**
     * @param list<string> $columns grouping columns, returned as keys in the same order
     *
     * @return list<array{keys: list<string>, counts: array{trips: int, problems: int, canceled: int, problemRate: ?float, cancelRate: ?float, avgDelay: ?float}}>
     */
    private function grouped(int $year, array $columns, string $tail): array
    {
        $select = '';
        foreach ($columns as $index => $column) {
            $select .= sprintf('%s AS key%d, ', $column, $index);
        }
        $rows = $this->connection->fetchAllAssociative(
            sprintf(
                'SELECT %s%s FROM trips WHERE local_month >= :first AND local_month <= :last %s',
                $select,
                self::COUNTS,
                $tail,
            ),
            ['first' => $year . '-01', 'last' => $year . '-12'],
        );

        return array_map(static fn(array $row): array => [
            'keys' => array_map(static fn(int $index): string => (string) $row['key' . $index], array_keys($columns)),
            'counts' => StatsView::counts(
                (int) $row['trips'],
                (int) $row['problems'],
                (int) $row['canceled'],
                (int) $row['delay_sum'],
                (int) $row['running'],
            ),
        ], $rows);
    }
}
