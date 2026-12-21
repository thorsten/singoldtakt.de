<?php

declare(strict_types=1);

namespace App\Tests\Unit\Timetable;

use App\Timetable\ParsedStop;
use App\Timetable\TimetableParser;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the synthetic examples in tests/Fixtures/timetables, not yet against real answers.
 */
final class TimetableParserTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/timetables/';

    /**
     * @return array<string, ParsedStop>
     */
    private static function parse(string $file): array
    {
        $stops = new TimetableParser()->parse((string) file_get_contents(self::FIXTURES . $file), '8005444');
        $byId = [];
        foreach ($stops as $stop) {
            $byId[$stop->id] = $stop;
        }

        return $byId;
    }

    public function testReadsPlannedTrainsAndSkipsStopsWithoutId(): void
    {
        $stops = self::parse('synthetic-plan.xml');

        static::assertCount(4, $stops);
        $re = $stops['-1000000000000000001-2612210700-5'];
        static::assertSame('8005444', $re->eva);
        static::assertSame('RE', $re->trainType);
        static::assertSame('99901', $re->trainNumber);
        static::assertSame('800734', $re->trainOwner);
        static::assertSame('Memmingen', $re->origin);
        static::assertSame('Augsburg Hbf', $re->destination);
        static::assertSame('2', $re->platformPlanned);
        static::assertNull($re->platformChanged);
        static::assertNull($re->line);
    }

    public function testConvertsLocalTimesToUtc(): void
    {
        $re = self::parse('synthetic-plan.xml')['-1000000000000000001-2612210700-5'];

        // 21.12.2026 07:00 in Schwabmünchen (CET) is 06:00 UTC
        static::assertSame('2026-12-21T06:00:00+00:00', $re->depPlanned?->format(DATE_ATOM));
        static::assertSame('2026-12-21T05:59:00+00:00', $re->arrPlanned?->format(DATE_ATOM));
    }

    public function testConvertsSummerTimeToUtc(): void
    {
        $xml = '<timetable><s id="x"><dp pt="2607010700"/></s></timetable>';
        $stop = new TimetableParser()->parse($xml)[0];

        static::assertSame('2026-07-01T05:00:00+00:00', $stop->depPlanned?->format(DATE_ATOM));
        static::assertNull($stop->eva);
    }

    public function testPrefersTheDepartureLine(): void
    {
        static::assertSame('RB77', self::parse('synthetic-plan.xml')['-1000000000000000002-2612210737-3']->line);
    }

    public function testTrainEndingHereHasThisStationAsDestination(): void
    {
        $ending = self::parse('synthetic-plan.xml')['-1000000000000000003-2612210745-7'];

        static::assertSame('Augsburg Hbf', $ending->origin);
        static::assertSame('Schwabmünchen', $ending->destination);
        static::assertNull($ending->depPlanned);
    }

    public function testTrainStartingHereHasThisStationAsOrigin(): void
    {
        $starting = self::parse('synthetic-plan.xml')['-1000000000000000004-2612210750-1'];

        static::assertSame('Schwabmünchen', $starting->origin);
        static::assertSame('Buchloe', $starting->destination);
    }

    public function testReadsChangesAndCancellations(): void
    {
        $stops = self::parse('synthetic-fchg.xml');

        $delayed = $stops['-1000000000000000001-2612210700-5'];
        static::assertSame('2026-12-21T06:12:00+00:00', $delayed->depChanged?->format(DATE_ATOM));
        static::assertSame('2026-12-21T06:11:00+00:00', $delayed->arrChanged?->format(DATE_ATOM));
        static::assertSame('3', $delayed->platformChanged);
        static::assertNull($delayed->trainType);
        static::assertNull($delayed->depPlanned);
        static::assertNull($delayed->destination);

        $canceled = $stops['-1000000000000000002-2612210737-3'];
        static::assertSame('c', $canceled->arrStatus);
        static::assertSame('c', $canceled->depStatus);
    }

    public function testEmptyAttributesAreNull(): void
    {
        $stop = self::parse('synthetic-fchg.xml')['-1000000000000000003-2612210745-7'];

        static::assertNull($stop->arrChanged);
        static::assertNull($stop->platformChanged);
        // A change answer never claims that a train ends here
        static::assertNull($stop->destination);
    }

    public function testIgnoresMalformedTimesAndPaths(): void
    {
        $xml = '<timetable station="X"><s id="y"><ar pt="26122107" ppth="|"/><dp pt="abc" ppth=" | "/></s></timetable>';
        $stop = new TimetableParser()->parse($xml)[0];

        static::assertNull($stop->arrPlanned);
        static::assertNull($stop->depPlanned);
        static::assertNull($stop->origin);
        static::assertNull($stop->destination);
    }

    public function testReturnsNothingForBrokenOrEmptyAnswers(): void
    {
        $parser = new TimetableParser();

        static::assertSame([], $parser->parse('not xml'));
        static::assertSame([], $parser->parse(''));
        static::assertSame([], $parser->parse('<timetable station="Schwabmünchen"/>'));
    }
}
