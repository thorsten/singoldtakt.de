<?php

declare(strict_types=1);

namespace App\Connection;

use App\Entity\Stop;
use App\Repository\StopRepository;
use App\Stats\StatsView;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Changes in Augsburg of the last days, grouped by feeder (local time, train type, line). Only changes whose planned
 * arrival lies at least SETTLED_MINUTES back count, so the real times are known.
 */
final readonly class ConnectionStats
{
    private const int SETTLED_MINUTES = 60;

    private DateTimeZone $zone;

    public function __construct(
        private StopRepository $stops,
        private ConnectionEvaluator $evaluator,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        #[Autowire('%app.hub.eva%')]
        private string $hubEva,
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
     *     directions: array<string, list<array<string, mixed>>>,
     * }
     */
    public function summary(): array
    {
        $until = $this->clock->now()->modify(sprintf('-%d minutes', self::SETTLED_MINUTES));
        $from = $until->modify(sprintf('-%d days', $this->days));
        // The feeder leaves Schwabmünchen up to an hour before it reaches Augsburg, the connection up to two after
        $home = $this->stops->findPlannedBetween($this->eva, $from->modify('-1 hour'), $until->modify('+3 hours'));
        $hub = $this->stops->findPlannedBetween($this->hubEva, $from->modify('-1 hour'), $until->modify('+3 hours'));
        $connections = array_filter(
            $this->evaluator->evaluate($home, $hub, $this->hubEva . ':'),
            static fn(Connection $connection): bool => (
                $connection->arrivalPlanned >= $from
                && $connection->arrivalPlanned < $until
            ),
        );

        $groups = [Connection::TO_MUNICH => [], Connection::FROM_MUNICH => []];
        foreach ($connections as $connection) {
            $groups[$connection->direction][$this->key($connection)][] = $connection;
        }

        $directions = [];
        foreach ($groups as $direction => $byFeeder) {
            ksort($byFeeder);
            $directions[$direction] = array_values(array_map($this->row(...), $byFeeder));
        }

        return [
            'from' => $from->setTimezone($this->zone)->format('Y-m-d'),
            'until' => $until->setTimezone($this->zone)->format('Y-m-d'),
            'changeMinutes' => ConnectionEvaluator::CHANGE_MINUTES,
            'directions' => $directions,
        ];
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
