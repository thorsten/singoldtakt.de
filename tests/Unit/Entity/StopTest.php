<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Stop;
use App\Timetable\ParsedStop;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class StopTest extends TestCase
{
    public function testEmptyValuesNeverReplaceKnownOnes(): void
    {
        $first = new DateTimeImmutable('2026-12-21 05:00:00');
        $later = new DateTimeImmutable('2026-12-21 05:10:00');
        $planned = new DateTimeImmutable('2026-12-21 06:00:00');
        $changed = new DateTimeImmutable('2026-12-21 06:12:00');

        $stop = new Stop('a', '8005444', $first);
        $stop->merge(
            new ParsedStop(
                'a',
                trainType: 'RE',
                trainNumber: '1',
                destination: 'Augsburg Hbf',
                platformPlanned: '2',
                depPlanned: $planned,
            ),
            $first,
        );
        $stop->merge(
            new ParsedStop(
                'a',
                eva: '8005444',
                platformChanged: '3',
                depChanged: $changed,
                depStatus: 'c',
                depTimeType: 'PREVIEW',
            ),
            $later,
        );

        static::assertSame('RE', $stop->trainType);
        static::assertSame('1', $stop->trainNumber);
        static::assertSame('Augsburg Hbf', $stop->destination);
        static::assertSame('2', $stop->platformPlanned);
        static::assertSame('3', $stop->platformChanged);
        static::assertSame($planned, $stop->depPlanned);
        static::assertSame($changed, $stop->depChanged);
        static::assertSame('c', $stop->depStatus);
        static::assertSame('PREVIEW', $stop->depTimeType);
        static::assertSame($first, $stop->firstSeen);
        static::assertSame($later, $stop->updatedAt);
        static::assertSame($first, $stop->depSeenAt);
    }

    public function testOnlyADepartureBoardRefreshesDepSeenAt(): void
    {
        $first = new DateTimeImmutable('2026-12-21 05:00:00');
        $later = new DateTimeImmutable('2026-12-21 05:00:05');
        $stop = new Stop('a', '8005444', $first);
        static::assertNull($stop->depSeenAt);

        $stop->merge(new ParsedStop('a', depPlanned: new DateTimeImmutable('2026-12-21 06:00:00')), $first);
        $stop->merge(new ParsedStop('a', arrPlanned: new DateTimeImmutable('2026-12-21 05:58:00')), $later);

        static::assertSame($first, $stop->depSeenAt);
        static::assertSame($later, $stop->updatedAt);
    }

    public function testStatusOfACoveredSideIsTakenAsIs(): void
    {
        $now = new DateTimeImmutable('2026-12-21 05:00:00');
        $stop = new Stop('a', '8005444', $now);
        $stop->merge(
            new ParsedStop('a', depStatus: 'c', depTimeType: 'SCHEDULE', arrStatus: 'c', arrTimeType: 'SCHEDULE'),
            $now,
        );

        // The cancellation of the departure is withdrawn; the arrival is not part of this answer
        $stop->merge(new ParsedStop('a', depTimeType: 'PREVIEW'), $now);

        static::assertNull($stop->depStatus);
        static::assertSame('PREVIEW', $stop->depTimeType);
        static::assertSame('c', $stop->arrStatus);
        static::assertSame('SCHEDULE', $stop->arrTimeType);
    }
}
