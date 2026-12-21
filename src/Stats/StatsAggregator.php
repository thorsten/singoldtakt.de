<?php

declare(strict_types=1);

namespace App\Stats;

use Doctrine\DBAL\Connection;

/**
 * Recomputes train_stats from trips in one transaction (plain SQL that runs on MariaDB and SQLite).
 */
final readonly class StatsAggregator
{
    /** dimension => trips column used as bucket */
    private const array TRAIN_DIMENSIONS = ['weekday' => 'weekday', 'month' => 'local_month'];
    private const array STATION_DIMENSIONS = ['weekday' => 'weekday', 'month' => 'local_month', 'hour' => 'hour'];

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return int rows written
     */
    public function recompute(): int
    {
        return $this->connection->transactional(static function (Connection $db): int {
            $db->executeStatement('DELETE FROM train_stats');
            $insert = 'INSERT INTO train_stats (train_id, dimension, bucket, trips, problems, canceled, delay_sum, running) ';
            $counts =
                'COUNT(*), COALESCE(SUM(problem), 0), COALESCE(SUM(canceled), 0),'
                . ' COALESCE(SUM(CASE WHEN canceled = 0 THEN delay_min ELSE 0 END), 0),'
                . ' COALESCE(SUM(CASE WHEN canceled = 0 THEN 1 ELSE 0 END), 0) FROM trips';

            $rows = (int) $db->executeStatement($insert . "SELECT train_id, 'all', 'all', {$counts} GROUP BY train_id");
            foreach (self::TRAIN_DIMENSIONS as $dimension => $column) {
                $rows += (int) $db->executeStatement(
                    $insert . "SELECT train_id, '{$dimension}', {$column}, {$counts} GROUP BY train_id, {$column}",
                );
            }

            $rows += (int) $db->executeStatement($insert . "SELECT NULL, 'all', 'all', {$counts}");
            foreach (self::STATION_DIMENSIONS as $dimension => $column) {
                $rows += (int) $db->executeStatement(
                    $insert . "SELECT NULL, '{$dimension}', {$column}, {$counts} GROUP BY {$column}",
                );
            }
            foreach ([Direction::AUGSBURG, Direction::SOUTH] as $direction) {
                $rows += (int) $db->executeStatement(
                    $insert
                    . "SELECT NULL, 'type_{$direction}', train_type, {$counts}"
                    . " WHERE direction = '{$direction}' GROUP BY train_type",
                );
            }

            return $rows;
        });
    }
}
