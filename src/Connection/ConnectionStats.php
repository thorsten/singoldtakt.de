<?php

declare(strict_types=1);

namespace App\Connection;

use App\Entity\Stop;
use App\Repository\ArchiveStopRepository;
use App\Repository\StopRepository;
use App\Stats\StatsView;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Changes at each change station (Augsburg Hbf, Buchloe) of the last days, grouped by feeder (local time, train type,
 * line). Only changes whose planned arrival lies at least SETTLED_MINUTES back count, so the real times are known.
 * Changes before the first stop the collector saw at the change station come from the archive, later ones from the
 * collector; the planned arrival there decides, so no change counts twice (docs/DECISIONS.md, "Anschluss: Rückblick
 * aus dem Archiv").
 */
final readonly class ConnectionStats
{
    private const int SETTLED_MINUTES = 60;

    private DateTimeZone $zone;

    public function __construct(
        private StopRepository $stops,
        private ArchiveStopRepository $archive,
        private ConnectionEvaluator $evaluator,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        private Hubs $hubs,
        #[Autowire('%app.connection.days%')]
        private int $days,
        #[Autowire('%app.timezone%')]
        string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    /**
     * @return array{
     *     from: string,
     *     until: string,
     *     changeMinutes: int,
     *     hubs: list<array{
     *         key: string,
     *         name: string,
     *         liveSince: ?string,
     *         directions: array<string, list<array<string, mixed>>>,
     *     }>,
     * }
     */
    public function summary(): array
    {
        $until = $this->clock->now()->modify(sprintf('-%d minutes', self::SETTLED_MINUTES));
        $from = $until->modify(sprintf('-%d days', $this->days));

        return [
            'from' => $from->setTimezone($this->zone)->format('Y-m-d'),
            'until' => $until->setTimezone($this->zone)->format('Y-m-d'),
            'changeMinutes' => ConnectionEvaluator::CHANGE_MINUTES,
            'hubs' => array_map(
                function (Hub $hub) use ($from, $until): array {
                    // The collector at the change station takes over with the first stop it saw
                    $liveFrom = $this->stops->earliestPlanned($hub->eva);

                    return [
                        'key' => $hub->key,
                        'name' => $hub->name,
                        'liveSince' => $liveFrom?->setTimezone($this->zone)->format('Y-m-d'),
                        'directions' => $this->directions($hub, $from, $until, $liveFrom ?? $until),
                    ];
                },
                $this->hubs->all,
            ),
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function directions(
        Hub $hub,
        DateTimeImmutable $from,
        DateTimeImmutable $until,
        DateTimeImmutable $liveFrom,
    ): array {
        $connections = [
            ...$this->archived($hub, $from, min($until, $liveFrom)),
            ...$this->live($hub, max($from, $liveFrom), $until),
        ];

        $groups = [Connection::TO_MUNICH => [], Connection::FROM_MUNICH => []];
        foreach ($connections as $connection) {
            $groups[$connection->direction][$this->key($connection)][] = $connection;
        }

        $directions = [];
        foreach ($groups as $direction => $byFeeder) {
            ksort($byFeeder);
            $directions[$direction] = array_values(array_map($this->row(...), $byFeeder));
        }

        return $directions;
    }

    /**
     * @return list<Connection>
     */
    private function live(Hub $hub, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        if ($from >= $until) {
            return [];
        }
        // The feeder leaves Schwabmünchen up to an hour before it reaches the change station, the connection up to two
        // hours after
        $home = $this->stops->findPlannedBetween($this->eva, $from->modify('-1 hour'), $until->modify('+3 hours'));
        $stops = $this->stops->findPlannedBetween($hub->eva, $from->modify('-1 hour'), $until->modify('+3 hours'));

        return self::within($this->evaluator->evaluate($home, $stops, $hub->prefix()), $from, $until);
    }

    /**
     * @return list<Connection>
     */
    private function archived(Hub $hub, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        if ($from >= $until) {
            return [];
        }
        $home = $this->archive->findPlannedBetween($this->eva, $from->modify('-1 hour'), $until->modify('+3 hours'));
        $stops = $this->archive->findPlannedBetween($hub->eva, $from->modify('-1 hour'), $until->modify('+3 hours'));

        return self::within(
            $this->evaluator->evaluate(
                ArchiveStops::toStops($home),
                ArchiveStops::toStops($stops, $hub->prefix()),
                $hub->prefix(),
            ),
            $from,
            $until,
        );
    }

    /**
     * @param list<Connection> $connections
     *
     * @return list<Connection>
     */
    private static function within(array $connections, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return array_values(array_filter(
            $connections,
            static fn(Connection $connection): bool => (
                $connection->arrivalPlanned >= $from
                && $connection->arrivalPlanned < $until
            ),
        ));
    }

    private function key(Connection $connection): string
    {
        $feeder = $connection->feeder;

        return sprintf(
            '%s %s %s',
            $this->localTime($this->feederTime($connection)),
            $feeder->trainType ?? '?',
            $feeder->line ?? '',
        );
    }

    private function feederTime(Connection $connection): DateTimeImmutable
    {
        return Connection::TO_MUNICH === $connection->direction
            ? $connection->feeder->depPlanned ?? $connection->arrivalPlanned
            : $connection->arrivalPlanned;
    }

    private function localTime(DateTimeImmutable $time): string
    {
        return $time->setTimezone($this->zone)->format('H:i');
    }

    /**
     * @param list<Connection> $connections of one feeder
     *
     * @return array<string, mixed>
     */
    private function row(array $connections): array
    {
        $first = $connections[count($connections) - 1] ?? throw new \LogicException('Empty group.');
        $count = static fn(string $outcome): int => count(array_filter(
            $connections,
            static fn(Connection $connection): bool => $outcome === $connection->outcome,
        ));
        $waits = array_values(array_filter(
            array_map(static fn(Connection $connection): ?int => $connection->waitMin, $connections),
            is_int(...),
        ));
        $reached = $count(Connection::REACHED);
        $missed = $count(Connection::MISSED);
        $evaluated = $reached + $missed;

        return [
            'feeder' => self::train($first->feeder, $this->localTime($this->feederTime($first))),
            'arrival' => $this->localTime($first->arrivalPlanned),
            'connection' => null === $first->planned
                ? null
                : self::train($first->planned, $this->localTime($first->planned->depPlanned ?? $first->arrivalPlanned)),
            'days' => count($connections),
            'reached' => $reached,
            'missed' => $missed,
            'feederCanceled' => $count(Connection::FEEDER_CANCELED),
            'noConnection' => $count(Connection::NO_CONNECTION),
            'reachedRate' => StatsView::rate($reached, $evaluated),
            'avgWait' => [] === $waits ? null : round(array_sum($waits) / count($waits), 1),
        ];
    }

    /**
     * @return array{time: string, type: ?string, line: ?string, number: ?string, origin: ?string, destination: ?string}
     */
    private static function train(Stop $stop, string $time): array
    {
        return [
            'time' => $time,
            'type' => $stop->trainType,
            'line' => $stop->line,
            'number' => $stop->trainNumber,
            'origin' => $stop->origin,
            'destination' => $stop->destination,
        ];
    }
}
