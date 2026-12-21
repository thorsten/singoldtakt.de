<?php

declare(strict_types=1);

namespace App\Tests\Unit\Timetable;

use App\Timetable\BoardParser;
use App\Timetable\ParsedStop;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the synthetic examples in tests/Fixtures/openboards, not yet against real answers.
 */
final class BoardParserTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/openboards/';

    /**
     * @return array<string, ParsedStop>
     */
    private static function departures(): array
    {
        return self::byId(new BoardParser()->parseDepartures((string) file_get_contents(self::FIXTURES
        . 'synthetic-departures.json'))->stops);
    }

    /**
     * @return array<string, ParsedStop>
     */
    private static function arrivals(): array
    {
        return self::byId(new BoardParser()->parseArrivals((string) file_get_contents(self::FIXTURES
        . 'synthetic-arrivals.json'))->stops);
    }

    /**
     * @param list<ParsedStop> $stops
     *
     * @return array<string, ParsedStop>
     */
    private static function byId(array $stops): array
    {
        $byId = [];
        foreach ($stops as $stop) {
            $byId[$stop->id] = $stop;
        }

        return $byId;
    }

    public function testReadsDeparturesAndSkipsEntriesWithoutJourney(): void
    {
        $stops = self::departures();

        static::assertSame(['syn-journey-1', 'syn-journey-2', 'syn-journey-4'], array_keys($stops));
        $re = $stops['syn-journey-1'];
        static::assertSame('8005444', $re->eva);
        static::assertSame('RE', $re->trainType);
        static::assertSame('99901', $re->trainNumber);
        static::assertSame('SYNRE', $re->trainOwner);
        static::assertSame('RE99', $re->line);
        static::assertSame('Beispielstadt Süd', $re->origin);
        static::assertSame('Beispielstadt Hbf', $re->destination);
        static::assertSame('2', $re->platformPlanned);
        static::assertSame('3', $re->platformChanged);
        static::assertNull($re->arrPlanned);
        static::assertNull($re->arrTimeType);
    }

    public function testConvertsTimesToUtcAndTakesForecastsAsChange(): void
    {
        $re = self::departures()['syn-journey-1'];

        static::assertSame('2026-12-21T06:00:00+00:00', $re->depPlanned?->format(DATE_ATOM));
        static::assertSame('2026-12-21T06:12:00+00:00', $re->depChanged?->format(DATE_ATOM));
        static::assertSame('PREVIEW', $re->depTimeType);
        static::assertNull($re->depStatus);
    }

    public function testScheduleTimeIsNoChange(): void
    {
        $cancelled = self::departures()['syn-journey-2'];

        static::assertNull($cancelled->depChanged);
        static::assertSame('SCHEDULE', $cancelled->depTimeType);
        static::assertSame('c', $cancelled->depStatus);
        static::assertNull($cancelled->line);
    }

    public function testAdditionalTrainStartingHere(): void
    {
        $additional = self::departures()['syn-journey-4'];

        static::assertSame('a', $additional->depStatus);
        static::assertSame('Schwabmünchen', $additional->origin);
        static::assertNull($additional->platformChanged);
    }

    public function testReadsArrivalsWithRealTimes(): void
    {
        $arrival = self::arrivals()['syn-journey-1'];

        static::assertSame('2026-12-21T05:59:00+00:00', $arrival->arrPlanned?->format(DATE_ATOM));
        static::assertSame('2026-12-21T06:11:00+00:00', $arrival->arrChanged?->format(DATE_ATOM));
        static::assertSame('REAL', $arrival->arrTimeType);
        static::assertNull($arrival->depPlanned);
    }

    public function testTrainEndingHereHasThisStationAsDestination(): void
    {
        $ending = self::arrivals()['syn-journey-3'];

        static::assertSame('Schwabmünchen', $ending->destination);
        // No German name in the answer: the first name is taken
        static::assertSame('Example City Central', $ending->origin);
        // Unknown administration: no operator code
        static::assertNull($ending->trainOwner);
    }

    public function testReportsTruncatedTransportTypes(): void
    {
        $parser = new BoardParser();

        static::assertSame(
            ['REGIONAL_TRAIN'],
            $parser->parseArrivals((string) file_get_contents(self::FIXTURES
            . 'synthetic-arrivals.json'))->truncatedTransportTypes,
        );
        static::assertSame(
            [],
            $parser->parseDepartures((string) file_get_contents(self::FIXTURES
            . 'synthetic-departures.json'))->truncatedTransportTypes,
        );
    }

    public function testIgnoresMalformedValues(): void
    {
        $json =
            '{"departures": [{"journeyId": "x", "evaNumber": 8005444, "timeSchedule": "not a time",'
            . ' "time": "", "timeType": "REAL", "transport": "broken", "journeyInfo": {"origin": []}}],'
            . ' "stopPlaces": [{"evaNumber": "1"}, "broken"], "administrations": [{"administrationId": "a"}]}';
        $stop = new BoardParser()->parseDepartures($json)->stops[0];

        static::assertSame('8005444', $stop->eva);
        static::assertNull($stop->depPlanned);
        static::assertNull($stop->depChanged);
        static::assertNull($stop->trainType);
        static::assertNull($stop->origin);
    }

    public function testReturnsNothingForBrokenOrEmptyAnswers(): void
    {
        $parser = new BoardParser();

        static::assertSame([], $parser->parseDepartures('not json')->stops);
        static::assertSame([], $parser->parseDepartures('"text"')->stops);
        static::assertSame([], $parser->parseArrivals('')->stops);
        static::assertSame([], $parser->parseArrivals('{"arrivals": []}')->stops);
        static::assertSame([], $parser->parseArrivals('{"arrivals": "none"}')->truncatedTransportTypes);
    }
}
