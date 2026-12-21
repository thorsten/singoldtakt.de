<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stats;

use App\Entity\Train;
use App\Stats\TrainMatcher;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Recognising a train over time (docs/PLAN.md 5.3). The cases come from the archive 11/2025 to 11/2026.
 */
final class TrainMatcherTest extends TestCase
{
    /**
     * @param list<string> $numbers
     */
    private static function train(string $type, string $time, string $destination, array $numbers): Train
    {
        $train = new Train($type, $time, $destination, new DateTimeImmutable('2026-01-01 06:00'));
        $train->numbers = $numbers;

        return $train;
    }

    public function testSameNumberAfterATimeShiftIsTheSameTrain(): void
    {
        // RE 57411 left at 09:29 until the timetable change in December 2025, at 09:30 afterwards
        $train = self::train('RE', '09:29', 'Augsburg Hbf', ['57411']);

        static::assertSame($train, TrainMatcher::match([$train], 'RE', 'Augsburg Hbf', '09:30', ['57411']));
    }

    public function testNewNumberWithSameDestinationAndTimeIsTheSameTrain(): void
    {
        // BRB 09:48 to Augsburg ran as 55807 and as 62743
        $train = self::train('BRB', '09:48', 'Augsburg Hbf', ['55807']);

        static::assertSame($train, TrainMatcher::match([$train], 'BRB', 'Augsburg Hbf', '09:48', ['62743']));
        static::assertNull(TrainMatcher::match([$train], 'BRB', 'Füssen', '09:48', ['62744']));
    }

    public function testKnownNumberKeepsTheTrainWhenItTurnsEarly(): void
    {
        // RE 57410 runs to Kempten, on some days only to Buchloe
        $train = self::train('RE', '10:27', 'Kempten(Allgäu)Hbf', ['57410']);

        static::assertSame($train, TrainMatcher::match([$train], 'RE', 'Buchloe', '10:26', ['57410']));
    }

    public function testNumberAloneIsNotEnough(): void
    {
        // BRB 62733 runs at 07:37 and at 07:48 in parallel: two trains
        $early = self::train('BRB', '07:37', 'Augsburg Hbf', ['62733']);

        static::assertNull(TrainMatcher::match([$early], 'BRB', 'Augsburg Hbf', '07:48', ['62733']));
    }

    public function testOtherTrainTypeIsAnotherTrain(): void
    {
        // Number 98923 of a replacement train appears with a RE at 07:00 and a BRB at 09:48
        $train = self::train('BRB', '07:00', 'Augsburg Hbf', ['98923']);

        static::assertNull(TrainMatcher::match([$train], 'RE', 'Augsburg Hbf', '07:00', ['98923']));
    }

    public function testKnownNumberBeatsCloserTime(): void
    {
        $byDestination = self::train('RE', '21:04', 'Augsburg Hbf', ['57661']);
        $byNumber = self::train('RE', '21:08', 'Augsburg Hbf', ['3287']);

        static::assertSame($byNumber, TrainMatcher::match(
            [$byDestination, $byNumber],
            'RE',
            'Augsburg Hbf',
            '21:04',
            ['3287'],
        ));
    }

    public function testClosestTimeWins(): void
    {
        $far = self::train('RE', '23:49', 'Memmingen', ['1']);
        $near = self::train('RE', '23:52', 'Memmingen', ['2']);

        static::assertSame($near, TrainMatcher::match([$far, $near], 'RE', 'Memmingen', '23:53', ['3']));
    }

    public function testDistanceWrapsAroundMidnight(): void
    {
        static::assertSame(5, TrainMatcher::distance('23:58', '00:03'));
        static::assertSame(30, TrainMatcher::distance('07:00', '06:30'));
    }

    public function testTrainKeepsTimeAndDestinationOfItsLatestTrip(): void
    {
        $train = self::train('RE', '09:29', 'Augsburg Hbf', ['57411']);
        $train->see(new DateTimeImmutable('2026-02-01 08:30'), '09:30', 'Augsburg Hbf', ['22133']);
        $train->see(new DateTimeImmutable('2025-12-01 08:29'), '09:28', 'Bobingen', ['57411']);

        static::assertSame('09:30', $train->localTime);
        static::assertSame('Augsburg Hbf', $train->destination);
        static::assertSame(['57411', '22133'], $train->numbers);
        static::assertSame('2025-12-01 08:29', $train->firstSeen->format('Y-m-d H:i'));
        static::assertSame('2026-02-01 08:30', $train->lastSeen->format('Y-m-d H:i'));
    }
}
