<?php

declare(strict_types=1);

namespace App\Tests\Unit\Timetable;

use App\Timetable\BoardParser;
use App\Timetable\ParsedStop;
use PHPUnit\Framework\TestCase;

/**
 * Augsburg Hbf, the change for the connection to München (docs/PLAN.md phase 7). Real, shortened answers of
 * 21.12.2026, 22:51 Uhr (tests/Fixtures/openboards/real-augsburg-*.json, real-evening-*.json).
 */
final class BoardParserAugsburgTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/openboards/';

    /**
     * @return array<int, ParsedStop> by train number
     */
    private static function board(string $file): array
    {
        $json = (string) file_get_contents(self::FIXTURES . $file . '.json');
        $parser = new BoardParser();
        $board = str_ends_with($file, 'departures') ? $parser->parseDepartures($json) : $parser->parseArrivals($json);

        $byNumber = [];
        foreach ($board->stops as $stop) {
            $byNumber[(int) $stop->trainNumber] = $stop;
        }

        return $byNumber;
    }

    public function testReadsTheRegionalTrainsToAndFromMuenchen(): void
    {
        $departures = self::board('real-augsburg-departures');

        // RE9 of Arverio: category ARV, not RE
        $toMunich = $departures[57087];
        static::assertSame('8000013', $toMunich->eva);
        static::assertSame('ARV', $toMunich->trainType);
        static::assertSame('RE9', $toMunich->line);
        static::assertSame('Ulm Hbf', $toMunich->origin);
        static::assertSame('München Hbf', $toMunich->destination);

        $fromMunich = self::board('real-augsburg-arrivals')[57084];
        static::assertSame('München Hbf', $fromMunich->origin);
        static::assertSame('Ulm Hbf', $fromMunich->destination);
    }

    public function testTheSameJourneyHasTheSameIdInBothStations(): void
    {
        $augsburgDepartures = self::board('real-augsburg-departures');
        $augsburgArrivals = self::board('real-augsburg-arrivals');
        $homeDepartures = self::board('real-evening-departures');

        // RE 3292 leaves Augsburg at 22:32 and Schwabmünchen at 22:54
        static::assertSame($augsburgDepartures[3292]->id, $homeDepartures[3292]->id);
        static::assertSame('2026-12-21 21:32', $augsburgDepartures[3292]->depPlanned?->format('Y-m-d H:i'));
        static::assertSame('2026-12-21 21:54', $homeDepartures[3292]->depPlanned?->format('Y-m-d H:i'));

        // RE 57519 leaves Schwabmünchen at 22:06 and arrives in Augsburg at 22:23
        static::assertSame($homeDepartures[57519]->id, $augsburgArrivals[57519]->id);
        static::assertSame('2026-12-21 21:23', $augsburgArrivals[57519]->arrPlanned?->format('Y-m-d H:i'));
    }

    public function testNightTrainsComeAsInterRegionalTrains(): void
    {
        // Asked for REGIONAL_TRAIN, INTER_REGIONAL_TRAIN and CITY_TRAIN, the answer held the EN 50237 to Budapest:
        // the collector for Augsburg therefore asks for REGIONAL_TRAIN and CITY_TRAIN only
        $night = self::board('real-augsburg-departures')[50237];

        static::assertSame('EN', $night->trainType);
        static::assertSame('Budapest-Keleti', $night->destination);
    }
}
