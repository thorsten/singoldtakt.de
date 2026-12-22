<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Entity\Train;
use App\Entity\TripRecord;
use App\Stats\DelayBuffer;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Percentiles and classes of the delay of one train. The trips are made up for the test and written straight into
 * trips.
 */
final class DelayBufferTest extends KernelTestCase
{
    /**
     * @param list<int|null> $delays null for a cancelled trip
     */
    private function seed(array $delays): Train
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $train = new Train(
            'RE',
            '07:00',
            'Augsburg Hbf',
            new DateTimeImmutable('2026-12-20 06:00', new DateTimeZone('UTC')),
        );
        $entityManager->persist($train);
        // A second train, whose trips must not count
        $other = new Train(
            'BRB',
            '07:37',
            'Augsburg Hbf',
            new DateTimeImmutable('2026-12-20 06:37', new DateTimeZone('UTC')),
        );
        $entityManager->persist($other);
        foreach ([[$train, $delays], [$other, [90, 90]]] as [$owner, $list]) {
            foreach ($list as $day => $delay) {
                $date = new DateTimeImmutable(sprintf('2026-11-%02d', $day + 1));
                $entityManager->persist(
                    new TripRecord(
                        $owner,
                        $date->setTime(6, 0),
                        $date,
                        '2026-11',
                        $owner->localTime,
                        (int) $date->format('N'),
                        7,
                        $owner->trainType,
                        'Augsburg Hbf',
                        'augsburg',
                        '1',
                        $delay ?? 0,
                        null === $delay,
                        null === $delay || $delay >= 6,
                        1,
                        'archive',
                    ),
                );
            }
        }
        $entityManager->flush();

        return $train;
    }

    private function buffer(int $minTrips): DelayBuffer
    {
        $connection = static::getContainer()->get('doctrine.dbal.default_connection');
        static::assertInstanceOf(Connection::class, $connection);

        return new DelayBuffer($connection, $minTrips);
    }

    public function testPercentilesAndClassesOfTheTripsThatRan(): void
    {
        $train = $this->seed([-1, 0, 2, 3, 5, 6, 8, 12, 20, 40, null]);

        $buffer = $this->buffer(10)->of($train);

        static::assertSame(10, $buffer['running']);
        static::assertSame(1, $buffer['canceled']);
        static::assertSame(10, $buffer['minTrips']);
        // Nearest rank over 0, 0, 2, 3, 5, 6, 8, 12, 20, 40 (early counts as 0)
        static::assertSame(['p50' => 5, 'p80' => 12, 'p90' => 20], $buffer['percentiles']);
        static::assertSame(
            [
                ['class' => 'punctual', 'trips' => 5, 'rate' => 45.5],
                ['class' => '6-10', 'trips' => 2, 'rate' => 18.2],
                ['class' => '11-15', 'trips' => 1, 'rate' => 9.1],
                ['class' => '16-30', 'trips' => 1, 'rate' => 9.1],
                ['class' => '31+', 'trips' => 1, 'rate' => 9.1],
                ['class' => 'canceled', 'trips' => 1, 'rate' => 9.1],
            ],
            $buffer['classes'],
        );
    }

    public function testNoPercentilesBelowTheMinimumOfTripsThatRan(): void
    {
        $train = $this->seed([0, 3, 7, null, null]);

        $buffer = $this->buffer(4)->of($train);

        static::assertSame(3, $buffer['running']);
        static::assertNull($buffer['percentiles']);
        static::assertSame(2, $buffer['classes'][5]['trips']);
    }

    public function testTrainWithoutTrips(): void
    {
        $train = $this->seed([]);

        $buffer = $this->buffer(1)->of($train);

        static::assertSame(0, $buffer['running']);
        static::assertNull($buffer['percentiles']);
        static::assertNull($buffer['classes'][0]['rate']);
    }
}
