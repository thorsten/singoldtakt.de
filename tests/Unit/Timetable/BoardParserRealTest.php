<?php

declare(strict_types=1);

namespace App\Tests\Unit\Timetable;

use App\Timetable\BoardParser;
use App\Timetable\ParsedStop;
use PHPUnit\Framework\TestCase;

/**
 * Against real, shortened answers of OpenBoards from 21.12.2026 (tests/Fixtures/openboards/real-*.json).
 */
final class BoardParserRealTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/openboards/';

    /**
     * @return array<int, ParsedStop> by train number
     */
    private static function board(string $kind): array
    {
        $json = (string) file_get_contents(self::FIXTURES . 'real-' . $kind . '.json');
        $parser = new BoardParser();
        $board = 'departures' === $kind ? $parser->parseDepartures($json) : $parser->parseArrivals($json);
        static::assertSame([], $board->truncatedTransportTypes);

        $byNumber = [];
        foreach ($board->stops as $stop) {
            $byNumber[(int) $stop->trainNumber] = $stop;
        }

        return $byNumber;
    }

    public function testReadsARegionalExpressWithRealDepartureTime(): void
    {
        $re = self::board('departures')[57426];

        static::assertSame('20261221-50999f0a-d9a2-3e61-ae41-4325f845cf9c', $re->id);
        static::assertSame('8005444', $re->eva);
        static::assertSame('RE', $re->trainType);
        static::assertSame('RE79', $re->line);
        static::assertSame('DB', $re->trainOwner);
        static::assertSame('Augsburg Hbf', $re->origin);
        static::assertSame('Kempten(Allgäu)Hbf', $re->destination);
        static::assertSame('1', $re->platformPlanned);
        static::assertSame('1', $re->platformChanged);
        // 18:26 local is 17:26 UTC; the real time keeps its seconds
        static::assertSame('2026-12-21 17:26:00', $re->depPlanned?->format('Y-m-d H:i:s'));
        static::assertSame('2026-12-21 17:27:29', $re->depChanged?->format('Y-m-d H:i:s'));
        static::assertSame('REAL', $re->depTimeType);
        static::assertNull($re->depStatus);
    }

    public function testReadsTheBayerischeRegiobahnStartingHere(): void
    {
        $brb = self::board('departures')[62789];

        static::assertSame('BRB', $brb->trainType);
        static::assertSame('RB77', $brb->line);
        static::assertSame('BRB', $brb->trainOwner);
        static::assertSame('Schwabmünchen', $brb->origin);
        static::assertSame('Augsburg Hbf', $brb->destination);
    }

    public function testForecastCountsAsChange(): void
    {
        $re = self::board('departures')[57431];

        static::assertSame('PREVIEW', $re->depTimeType);
        static::assertSame('2026-12-21 18:30:00', $re->depChanged?->format('Y-m-d H:i:s'));
    }

    public function testArrivalOfATrainEndingHere(): void
    {
        $brb = self::board('arrivals')[62768];

        static::assertSame('Schwabmünchen', $brb->destination);
        static::assertSame('2026-12-21 18:01:00', $brb->arrPlanned?->format('Y-m-d H:i:s'));
        static::assertSame('2026-12-21 18:02:47', $brb->arrChanged?->format('Y-m-d H:i:s'));
        static::assertSame('REAL', $brb->arrTimeType);
        static::assertNull($brb->depPlanned);
    }

    public function testDepartureAndArrivalShareTheJourneyId(): void
    {
        static::assertSame(self::board('departures')[57426]->id, self::board('arrivals')[57426]->id);
    }
}
