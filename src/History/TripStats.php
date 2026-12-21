<?php

declare(strict_types=1);

namespace App\History;

use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Groupings of trips for the plausibility check against docs/PLAN.md section 6. Months, weekdays and times of day are
 * local (Europe/Berlin).
 */
final readonly class TripStats
{
    /** Trains with this destination run towards Augsburg, all others towards the south */
    public const string NORTH = 'Augsburg Hbf';

    public const array WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    private DateTimeZone $zone;

    public function __construct(#[Autowire('%app.timezone%')] string $timezone)
    {
        $this->zone = new DateTimeZone($timezone);
    }

    /**
     * @param list<Trip> $trips
     */
    public function total(array $trips): Tally
    {
        $tally = new Tally();
        foreach ($trips as $trip) {
            $tally->count($trip);
        }

        return $tally;
    }

    /**
     * @param list<Trip> $trips
     *
     * @return array<string, Tally> by month (Y-m)
     */
    public function byMonth(array $trips): array
    {
        return $this->by($trips, fn(Trip $trip): string => $this->local($trip, 'Y-m'));
    }

    /**
     * @param list<Trip> $trips
     *
     * @return array<string, Tally> by "direction train type", e.g. "Augsburg RE", "Süden BRB"
     */
    public function byDirectionAndType(array $trips): array
    {
        $tallies = $this->by(
            $trips,
            static fn(Trip $trip): string => (
                (self::NORTH === $trip->destination ? 'Augsburg' : 'Süden') . ' ' . ($trip->trainType ?? '?')
            ),
        );
        ksort($tallies);

        return $tallies;
    }

    /**
     * Trains (local time of day, train type, destination) with the highest problem rate.
     *
     * @param list<Trip> $trips
     *
     * @return array<string, Tally> by "H:i type destination", worst first
     */
    public function ranking(array $trips, int $minTrips, int $limit): array
    {
        $tallies = array_filter(
            $this->by($trips, $this->train(...)),
            static fn(Tally $tally): bool => $tally->trips >= $minTrips,
        );
        uasort($tallies, static fn(Tally $a, Tally $b): int => $b->problemRate() <=> $a->problemRate());

        return array_slice($tallies, 0, $limit, true);
    }

    /**
     * One train of the ranking by local weekday, Monday first.
     *
     * @param list<Trip> $trips
     *
     * @return array<string, Tally> by "Mo" … "So", days without trips left out
     */
    public function weekdays(array $trips, string $train): array
    {
        $own = array_values(array_filter($trips, fn(Trip $trip): bool => $this->train($trip) === $train));
        $tallies = $this->by($own, fn(Trip $trip): string => self::WEEKDAYS[(int) $this->local($trip, 'N') - 1] ?? '?');

        return array_filter(array_merge(array_fill_keys(self::WEEKDAYS, null), $tallies));
    }

    private function train(Trip $trip): string
    {
        return $this->local($trip, 'H:i') . ' ' . ($trip->trainType ?? '?') . ' ' . ($trip->destination ?? '?');
    }

    private function local(Trip $trip, string $format): string
    {
        return $trip->planned->setTimezone($this->zone)->format($format);
    }

    /**
     * @param list<Trip> $trips
     * @param callable(Trip): string $key
     *
     * @return array<string, Tally>
     */
    private function by(array $trips, callable $key): array
    {
        $tallies = [];
        foreach ($trips as $trip) {
            $tallies[$key($trip)] ??= new Tally();
            $tallies[$key($trip)]->count($trip);
        }

        return $tallies;
    }
}
