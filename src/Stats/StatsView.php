<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use App\Entity\TrainStat;
use DateTimeInterface;

/**
 * JSON shapes shared by the API controllers. Rates are percent with one decimal, null without trips.
 */
final class StatsView
{
    /**
     * @return array{trips: int, problems: int, canceled: int, problemRate: ?float, cancelRate: ?float, avgDelay: ?float}
     */
    public static function counts(int $trips, int $problems, int $canceled, int $delaySum = 0, int $running = 0): array
    {
        return [
            'trips' => $trips,
            'problems' => $problems,
            'canceled' => $canceled,
            'problemRate' => self::rate($problems, $trips),
            'cancelRate' => self::rate($canceled, $trips),
            // Average delay in minutes of the trips that ran
            'avgDelay' => 0 === $running ? null : round($delaySum / $running, 1),
        ];
    }

    /**
     * @return array{trips: int, problems: int, canceled: int, problemRate: ?float, cancelRate: ?float, avgDelay: ?float}
     */
    public static function stat(?TrainStat $stat): array
    {
        return null === $stat
            ? self::counts(0, 0, 0)
            : self::counts($stat->trips, $stat->problems, $stat->canceled, $stat->delaySum, $stat->running);
    }

    /**
     * @return array{id: ?int, time: string, type: string, destination: ?string, direction: string, lastSeen: string}
     */
    public static function train(Train $train): array
    {
        return [
            'id' => $train->id,
            'time' => $train->localTime,
            'type' => $train->trainType,
            'destination' => $train->destination,
            'direction' => Direction::of($train->destination),
            'lastSeen' => $train->lastSeen->format(DateTimeInterface::ATOM),
        ];
    }

    public static function rate(int $part, int $total): ?float
    {
        return 0 === $total ? null : round((100 * $part) / $total, 1);
    }
}
