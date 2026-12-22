<?php

declare(strict_types=1);

namespace App\Tests\Unit\Connection;

use App\Connection\Connection;
use App\Connection\ConnectionEvaluator;
use App\Entity\Stop;
use App\Timetable\BoardParser;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Changes in Augsburg Hbf. The first test uses the real answers of 21.12.2026, 22:51 Uhr for Schwabmünchen and
 * Augsburg (tests/Fixtures/openboards/real-evening-*.json, real-augsburg-*.json); the others build made-up stops.
 */
final class ConnectionEvaluatorTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/openboards/';
    private const string PREFIX = '8000013:';

    /**
     * @return list<Stop>
     */
    private static function stops(string $name, string $prefix = ''): array
    {
        $parser = new BoardParser();
        $now = new DateTimeImmutable('2026-12-21 21:51', new DateTimeZone('UTC'));
        $byId = [];
        foreach (['departures', 'arrivals'] as $kind) {
            $json = (string) file_get_contents(self::FIXTURES . $name . '-' . $kind . '.json');
            $board = 'departures' === $kind ? $parser->parseDepartures($json) : $parser->parseArrivals($json);
            foreach ($board->stops as $parsed) {
                $stop = $byId[$prefix . $parsed->id] ?? new Stop($prefix . $parsed->id, (string) $parsed->eva, $now);
                $stop->merge($parsed, $now);
                $byId[$stop->id] = $stop;
            }
        }

        return array_values($byId);
    }

    private static function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-21 ' . $time, new DateTimeZone('UTC'));
    }

    private static function stop(string $id, string $eva, ?string $origin, ?string $destination): Stop
    {
        $stop = new Stop($id, $eva, self::utc('00:00'));
        $stop->trainType = 'RE';
        $stop->origin = $origin;
        $stop->destination = $destination;

        return $stop;
    }

    public function testRealEvening(): void
    {
        $connections = new ConnectionEvaluator()->evaluate(
            self::stops('real-evening'),
            self::stops('real-augsburg', self::PREFIX),
            self::PREFIX,
        );

        $byFeeder = [];
        foreach ($connections as $connection) {
            $byFeeder[$connection->direction . ' ' . ($connection->feeder->trainNumber ?? '?')] = $connection;
        }

        // RE 57519 arrives 22:22:40 (planned 22:23); RE9 57087 to München planned 22:37, forecast 22:38
        $hin = $byFeeder['hin 57519'];
        static::assertSame(Connection::REACHED, $hin->outcome);
        static::assertSame('57087', $hin->planned?->trainNumber);
        static::assertSame(1, $hin->waitMin);

        // RE9 57084 from München arrives 21:59 instead of 21:46; RE 3292 to Lindau via Schwabmünchen at 22:32 still works
        $rueck = $byFeeder['rueck 57084'];
        static::assertSame(Connection::REACHED, $rueck->outcome);
        static::assertSame('3292', $rueck->planned?->trainNumber);
        static::assertSame(0, $rueck->waitMin);

        // Trains from Schwabmünchen to the south and trains from Donauwörth are no feeders
        static::assertArrayNotHasKey('hin 3292', $byFeeder);
        static::assertArrayNotHasKey('rueck 57259', $byFeeder);
    }

    /**
     * Buchloe with the real answers of 22.12.2026, 06:30 Uhr (tests/Fixtures/openboards/real-buchloe-*.json). The
     * stops in Schwabmünchen are made up: the journeys of the real trains, times from the timetable.
     */
    public function testRealMorningInBuchloe(): void
    {
        $prefix = '8000057:';
        $home = [];
        foreach ([
            // RE 57402 to Kempten leaves Schwabmünchen at 06:26, RB 62725 and RE 3381 to Augsburg arrive later
            ['20261222-f39d9143-0e98-38f6-83e5-98f8a4645049', '57402', 'dep', '05:26'],
            ['20261222-4fbcc3cf-cd4c-3776-ab3c-23435d380bdd', '62725', 'arr', '05:57'],
            ['20261222-83011e9c-f85d-3aa5-9c6c-3c7d3c4349cc', '3381',  'arr', '06:10'],
        ] as [$id, $number, $side, $time]) {
            $stop = new Stop($id, '8005444', self::utc('00:00'));
            $stop->trainNumber = $number;
            $at = new DateTimeImmutable('2026-12-22 ' . $time, new DateTimeZone('UTC'));
            $stop->depPlanned = 'dep' === $side ? $at : null;
            $stop->arrPlanned = 'arr' === $side ? $at : null;
            $home[] = $stop;
        }

        $connections = new ConnectionEvaluator()->evaluate($home, self::stops('real-buchloe', $prefix), $prefix);
        $byFeeder = [];
        foreach ($connections as $connection) {
            $byFeeder[$connection->direction . ' ' . ($connection->feeder->trainNumber ?? '?')] = $connection;
        }

        // RE 57402 arrives 06:36 (planned 06:37); RB 58119 at 06:33 is too early, RE 78904 to München leaves 06:59
        // instead of 06:56
        $hin = $byFeeder['hin 57402'] ?? null;
        static::assertSame(Connection::REACHED, $hin?->outcome);
        static::assertSame('78904', $hin->planned?->trainNumber);
        static::assertSame(3, $hin->waitMin);

        // RE 78913 from München arrives 06:40 (planned 06:34); RB 62725 at 06:38 is too tight, RE 3381 leaves 06:55
        $rueck = $byFeeder['rueck 78913'] ?? null;
        static::assertSame(Connection::REACHED, $rueck?->outcome);
        static::assertSame('3381', $rueck->planned?->trainNumber);
        static::assertSame(4, $rueck->waitMin);
        static::assertCount(2, $connections);
    }

    /**
     * Made up: RE from Schwabmünchen 07:00, planned in Augsburg 07:17, to München at 07:25 and 07:55.
     *
     * @return array{home: list<Stop>, hub: list<Stop>, feeder: Stop, arrival: Stop, first: Stop, second: Stop}
     */
    private static function morning(): array
    {
        $feeder = self::stop('j1', '8005444', 'Kempten(Allgäu)Hbf', 'Augsburg Hbf');
        $feeder->depPlanned = self::utc('06:00');
        $arrival = self::stop(self::PREFIX . 'j1', '8000013', 'Kempten(Allgäu)Hbf', 'Augsburg Hbf');
        $arrival->arrPlanned = self::utc('06:17');
        $first = self::stop(self::PREFIX . 'm1', '8000013', 'Ulm Hbf', 'München Hbf');
        $first->depPlanned = self::utc('06:25');
        $second = self::stop(self::PREFIX . 'm2', '8000013', 'Ulm Hbf', 'München Hbf');
        $second->depPlanned = self::utc('06:55');
        // Too tight: only four minutes after the planned arrival
        $tight = self::stop(self::PREFIX . 'm0', '8000013', 'Donauwörth', 'München Hbf');
        $tight->depPlanned = self::utc('06:21');

        return [
            'home' => [$feeder],
            'hub' => [$arrival, $tight, $second, $first],
            'feeder' => $feeder,
            'arrival' => $arrival,
            'first' => $first,
            'second' => $second,
        ];
    }

    public function testLateFeederMissesTheConnection(): void
    {
        $morning = self::morning();
        $morning['arrival']->arrChanged = self::utc('06:22');
        $morning['second']->depChanged = self::utc('06:57');

        [$connection] = new ConnectionEvaluator()->evaluate($morning['home'], $morning['hub'], self::PREFIX);

        static::assertSame(Connection::MISSED, $connection->outcome);
        static::assertSame($morning['first'], $connection->planned);
        static::assertSame($morning['second'], $connection->taken);
        // Leaves at 06:57 instead of 06:25
        static::assertSame(32, $connection->waitMin);
    }

    public function testConnectionWaitsOrIsLateItself(): void
    {
        $morning = self::morning();
        $morning['arrival']->arrChanged = self::utc('06:22');
        $morning['first']->depChanged = self::utc('06:28');

        [$connection] = new ConnectionEvaluator()->evaluate($morning['home'], $morning['hub'], self::PREFIX);

        static::assertSame(Connection::REACHED, $connection->outcome);
        static::assertSame(3, $connection->waitMin);
    }

    public function testCancelledConnectionAndCancelledFeeder(): void
    {
        $morning = self::morning();
        $morning['first']->depStatus = 'c';
        [$connection] = new ConnectionEvaluator()->evaluate($morning['home'], $morning['hub'], self::PREFIX);
        static::assertSame(Connection::MISSED, $connection->outcome);
        static::assertSame($morning['second'], $connection->taken);

        $morning['feeder']->depStatus = 'c';
        [$canceled] = new ConnectionEvaluator()->evaluate($morning['home'], $morning['hub'], self::PREFIX);
        static::assertSame(Connection::FEEDER_CANCELED, $canceled->outcome);
        static::assertNull($canceled->waitMin);
    }

    public function testNothingToCatch(): void
    {
        $morning = self::morning();

        [$connection] = new ConnectionEvaluator()->evaluate($morning['home'], [$morning['arrival']], self::PREFIX);
        static::assertSame(Connection::NO_CONNECTION, $connection->outcome);

        $morning['first']->depStatus = 'c';
        $morning['second']->depStatus = 'c';
        [$missed] = new ConnectionEvaluator()->evaluate($morning['home'], $morning['hub'], self::PREFIX);
        static::assertSame(Connection::MISSED, $missed->outcome);
        static::assertNull($missed->taken);
        static::assertNull($missed->waitMin);
    }
}
