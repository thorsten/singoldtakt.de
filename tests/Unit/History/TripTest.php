<?php

declare(strict_types=1);

namespace App\Tests\Unit\History;

use App\Entity\ArchiveStop;
use App\Entity\Stop;
use App\History\HistoricStop;
use App\History\Trip;
use App\History\TripStats;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Counting rules of docs/PLAN.md 5.1 and 5.2. The values of the two-part train are those of the real archive rows
 * of 04.11.2026, 21:04 (tests/Fixtures/archive/real-rows.json).
 */
final class TripTest extends TestCase
{
    private static function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    private static function part(
        string $planned,
        string $type,
        string $destination,
        int $delay,
        bool $canceled,
        string $source = HistoricStop::ARCHIVE,
    ): HistoricStop {
        return new HistoricStop($source, self::utc($planned), $type, null, $destination, $canceled, $delay);
    }

    public function testCoupledPartsBecomeOneTrip(): void
    {
        // RE 57661 cancelled with 0 minutes, RE 3287 running 8 minutes late, both 21:04 local (20:04 UTC) to Augsburg
        $trips = Trip::group([
            self::part('2026-11-04 20:04', 'RE', 'Augsburg Hbf', 0, true),
            self::part('2026-11-04 20:04', 'RE', 'Augsburg Hbf', 8, false),
            self::part('2026-11-04 20:04', 'BRB', 'Augsburg Hbf', 1, false),
        ]);

        static::assertCount(2, $trips);
        static::assertSame(2, $trips[0]->parts);
        static::assertSame(8, $trips[0]->delayMin);
        static::assertFalse($trips[0]->canceled);
        static::assertTrue($trips[0]->isProblem());
        static::assertFalse($trips[1]->isProblem());
    }

    public function testTripIsCanceledOnlyIfAllPartsAre(): void
    {
        $trips = Trip::group([
            self::part('2026-11-04 20:04', 'RE', 'Augsburg Hbf', 0, true),
            self::part('2026-11-04 20:04', 'RE', 'Augsburg Hbf', 0, true, HistoricStop::LIVE),
        ]);

        static::assertTrue($trips[0]->canceled);
        static::assertTrue($trips[0]->live);
        static::assertTrue($trips[0]->isProblem());
    }

    public function testFiveMinutesIsPunctualSixIsNot(): void
    {
        [$five, $six] = Trip::group([
            self::part('2026-11-04 06:00', 'RE', 'Augsburg Hbf', 5, false),
            self::part('2026-11-04 07:00', 'RE', 'Augsburg Hbf', 6, false),
        ]);

        static::assertFalse($five->isProblem());
        static::assertTrue($six->isProblem());
    }

    public function testLiveDelayCutsOffSeconds(): void
    {
        $stop = new Stop('j1', '8005444', self::utc('2026-12-21 17:00'));
        $stop->depPlanned = self::utc('2026-12-21 17:26:00');
        $stop->depChanged = self::utc('2026-12-21 17:31:59');
        $stop->depStatus = null;

        $historic = HistoricStop::fromLive($stop);
        static::assertInstanceOf(HistoricStop::class, $historic);
        static::assertSame(5, $historic->delayMin);
        static::assertFalse($historic->canceled);

        $stop->depChanged = self::utc('2026-12-21 17:32:00');
        $stop->arrStatus = 'c';
        $late = HistoricStop::fromLive($stop);
        static::assertSame(6, $late?->delayMin);
        static::assertTrue($late->canceled);
    }

    public function testStopsWithoutPlannedTimeAreLeftOut(): void
    {
        static::assertNull(HistoricStop::fromLive(new Stop('j2', '8005444', self::utc('2026-12-21 17:00'))));
        static::assertNull(HistoricStop::fromArchive(new ArchiveStop('a1', self::utc('2026-12-21 17:00'))));
    }

    public function testArchiveStopTakesTheArchiveDelayOrComputesIt(): void
    {
        $stop = new ArchiveStop('a2', self::utc('2026-12-21 17:00'));
        $stop->arrPlanned = self::utc('2026-11-02 17:50');
        $stop->arrChanged = self::utc('2026-11-02 17:57');
        $stop->arrCanceled = true;

        $computed = HistoricStop::fromArchive($stop);
        static::assertSame(7, $computed?->delayMin);
        static::assertTrue($computed->canceled);

        $stop->delayMin = 3;
        static::assertSame(3, HistoricStop::fromArchive($stop)?->delayMin);
    }

    public function testStatsGroupLocally(): void
    {
        $trips = Trip::group([
            // 07:00 local on Monday 02.11.2026 and Tuesday 03.11.2026, the second one late
            self::part('2026-11-02 06:00', 'RE', 'Augsburg Hbf', 0, false),
            self::part('2026-11-03 06:00', 'RE', 'Augsburg Hbf', 9, false),
            // 00:30 local on 01.11.2026 is still 31.10.2026 in UTC
            self::part('2026-10-31 23:30', 'BRB', 'Füssen', 0, true),
        ]);
        $stats = new TripStats('Europe/Berlin');

        static::assertSame(['2026-11'], array_keys($stats->byMonth($trips)));
        static::assertSame(['Augsburg RE', 'Süden BRB'], array_keys($stats->byDirectionAndType($trips)));

        $total = $stats->total($trips);
        static::assertSame(3, $total->trips);
        static::assertEqualsWithDelta(66.67, $total->problemRate(), 0.01);
        static::assertEqualsWithDelta(33.33, $total->cancelRate(), 0.01);

        $ranking = $stats->ranking($trips, 2, 10);
        static::assertSame(['07:00 RE Augsburg Hbf'], array_keys($ranking));
        static::assertSame(50.0, $ranking['07:00 RE Augsburg Hbf']->problemRate());

        $days = $stats->weekdays($trips, '07:00 RE Augsburg Hbf');
        static::assertSame(['Mo', 'Di'], array_keys($days));
        static::assertSame(1, $days['Di']->problems);
    }

    public function testEmptyTallyHasRateZero(): void
    {
        $total = new TripStats('Europe/Berlin')->total([]);

        static::assertSame(0.0, $total->problemRate());
        static::assertSame(0.0, $total->cancelRate());
    }
}
