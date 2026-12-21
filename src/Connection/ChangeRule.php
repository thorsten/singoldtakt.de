<?php

declare(strict_types=1);

namespace App\Connection;

use App\Entity\Stop;
use DateTimeImmutable;

/**
 * One change in Augsburg Hbf: the planned connection is the first departure at least CHANGE_MINUTES after the planned
 * arrival; it is reached if it runs and leaves at least CHANGE_MINUTES after the actual arrival, otherwise the
 * passenger takes the first running train that still works.
 */
final class ChangeRule
{
    public const int CHANGE_MINUTES = 5;

    /**
     * @param Stop       $feeder     the feeder where the trip starts (Schwabmünchen, or Augsburg for trains from München)
     * @param Stop       $arrival    the feeder's arrival in Augsburg
     * @param list<Stop> $departures candidate departures in Augsburg
     */
    public static function change(string $direction, Stop $feeder, Stop $arrival, array $departures): Connection
    {
        $plannedArrival = $arrival->arrPlanned ?? throw new \LogicException('Arrival without planned time.');
        $planned = self::first(
            $departures,
            $plannedArrival,
            static fn(Stop $stop): ?DateTimeImmutable => $stop->depPlanned,
        );
        // A train from München may still run on after Augsburg: only its arrival counts
        $canceled = 'c' === $arrival->arrStatus || $feeder !== $arrival && 'c' === $feeder->depStatus;
        if ($canceled) {
            return new Connection(
                $direction,
                $feeder,
                $plannedArrival,
                $planned,
                null,
                Connection::FEEDER_CANCELED,
                null,
            );
        }
        if (null === $planned) {
            return new Connection($direction, $feeder, $plannedArrival, null, null, Connection::NO_CONNECTION, null);
        }

        $running = array_values(array_filter($departures, static fn(Stop $stop): bool => 'c' !== $stop->depStatus));
        $taken = self::first($running, $arrival->arrChanged ?? $plannedArrival, self::actualDeparture(...));
        $takenDeparture = null === $taken ? null : self::actualDeparture($taken);
        $plannedDeparture = $planned->depPlanned ?? $plannedArrival;

        return new Connection(
            $direction,
            $feeder,
            $plannedArrival,
            $planned,
            $taken,
            $taken === $planned ? Connection::REACHED : Connection::MISSED,
            null === $takenDeparture
                ? null
                : intdiv($takenDeparture->getTimestamp() - $plannedDeparture->getTimestamp(), 60),
        );
    }

    private static function actualDeparture(Stop $stop): ?DateTimeImmutable
    {
        return $stop->depChanged ?? $stop->depPlanned;
    }

    /**
     * Departure with the earliest time that is at least CHANGE_MINUTES after the arrival.
     *
     * @param list<Stop> $departures
     * @param callable(Stop): ?DateTimeImmutable $time
     */
    private static function first(array $departures, DateTimeImmutable $arrival, callable $time): ?Stop
    {
        $earliest = $arrival->modify(sprintf('+%d minutes', self::CHANGE_MINUTES));
        $best = null;
        $bestTime = null;
        foreach ($departures as $stop) {
            $at = $time($stop);
            if (null === $at || $at < $earliest || null !== $bestTime && $at >= $bestTime) {
                continue;
            }
            $best = $stop;
            $bestTime = $at;
        }

        return $best;
    }
}
