<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Entity\Train;
use App\Entity\TripRecord;
use App\Repository\TrainRepository;
use App\Stats\YearReview;
use App\Stats\YearTrips;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Review of a calendar year from trips. The trains and trips are made up for the test and written straight into
 * trains and trips.
 */
final class YearReviewTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    /** @var array<string, Train> */
    private array $trains = [];

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function trainRepository(): TrainRepository
    {
        $repository = static::getContainer()->get(TrainRepository::class);
        static::assertInstanceOf(TrainRepository::class, $repository);

        return $repository;
    }

    private function yearTrips(): YearTrips
    {
        $trips = static::getContainer()->get(YearTrips::class);
        static::assertInstanceOf(YearTrips::class, $trips);

        return $trips;
    }

    private function train(string $time, string $type, string $destination): Train
    {
        $key = $time . $type . $destination;
        if (!array_key_exists($key, $this->trains)) {
            $train = new Train(
                $type,
                $time,
                $destination,
                new DateTimeImmutable('2026-12-20 12:00', new DateTimeZone('UTC')),
            );
            $this->entityManager()->persist($train);
            $this->trains[$key] = $train;
        }

        return $this->trains[$key];
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5?: bool, 6?: string}> $trips
     *        date, time, type, destination, delay, canceled, source
     */
    private function seed(array $trips): void
    {
        $entityManager = $this->entityManager();
        foreach ($trips as $row) {
            [$date, $time, $type, $destination, $delay] = $row;
            $canceled = $row[5] ?? false;
            $source = $row[6] ?? 'archive';
            $planned = new DateTimeImmutable($date . ' ' . $time, new DateTimeZone('Europe/Berlin'));
            $entityManager->persist(
                new TripRecord(
                    $this->train($time, $type, $destination),
                    $planned->setTimezone(new DateTimeZone('UTC')),
                    new DateTimeImmutable($date),
                    substr($date, 0, 7),
                    $time,
                    (int) $planned->format('N'),
                    (int) $planned->format('G'),
                    $type,
                    $destination,
                    'Augsburg Hbf' === $destination ? 'augsburg' : 'sued',
                    '1',
                    $delay,
                    $canceled,
                    $canceled || $delay >= 6,
                    1,
                    $source,
                ),
            );
        }
        $entityManager->flush();
    }

    /**
     * A year with trips in January and an archived December.
     */
    private function seedYear(): void
    {
        $this->seed([
            // 31.12.2025 belongs to the year before
            ['2025-12-31', '07:00', 'RE', 'Augsburg Hbf', 30],
            ['2026-01-05', '07:00', 'RE', 'Augsburg Hbf', 10],
            ['2026-01-05', '07:37', 'BRB', 'Augsburg Hbf', 0],
            ['2026-01-05', '08:04', 'RE', 'Memmingen', 0, true],
            ['2026-01-06', '07:00', 'RE', 'Augsburg Hbf', 7],
            ['2026-01-06', '07:37', 'BRB', 'Augsburg Hbf', 2],
            ['2026-01-06', '08:04', 'RE', 'Memmingen', 8],
            ['2026-06-10', '07:00', 'RE', 'Augsburg Hbf', 0],
            ['2026-06-10', '07:37', 'BRB', 'Augsburg Hbf', 1],
            ['2026-12-01', '07:00', 'RE', 'Augsburg Hbf', 12],
            ['2026-12-01', '07:37', 'BRB', 'Augsburg Hbf', 0],
            ['2026-12-28', '07:00', 'RE', 'Augsburg Hbf', 0, false, 'live'],
            // 1.1.2027 belongs to the year after
            ['2027-01-01', '07:00', 'RE', 'Augsburg Hbf', 30, true],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function review(string $year, string $now): array
    {
        self::mockTime(new DateTimeImmutable($now, new DateTimeZone('UTC')));
        $this->client->request('GET', '/api/review/' . $year);
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testReviewWaitsUntilTheYearIsOver(): void
    {
        $this->seedYear();

        // 31.12.2026, 23:30 in Schwabmünchen
        static::assertSame(['year' => 2026, 'status' => 'pending'], $this->review('2026', '2026-12-31 22:30:00'));
    }

    public function testReviewWaitsForTheArchivedDecember(): void
    {
        $this->seed([
            ['2026-01-05', '07:00', 'RE', 'Augsburg Hbf', 10],
            ['2026-12-28', '07:00', 'RE', 'Augsburg Hbf', 0, false, 'live'],
        ]);

        static::assertSame(['year' => 2026, 'status' => 'pending'], $this->review('2026', '2027-01-03 10:00:00'));
    }

    public function testReviewCountsTheYear(): void
    {
        $this->seedYear();

        // 1.1.2027, 0:30 in Schwabmünchen
        $data = $this->review('2026', '2026-12-31 23:30:00');

        static::assertSame(2026, $data['year']);
        static::assertSame('ready', $data['status']);
        static::assertSame(['from' => '2026-01-05', 'until' => '2026-12-28'], $data['period']);
        // 11 trips: problems are the 10, 7, 8 and 12 minute ones and the cancelled one
        static::assertSame(
            [
                'trips' => 11,
                'problems' => 5,
                'canceled' => 1,
                'problemRate' => 45.5,
                'cancelRate' => 9.1,
                'avgDelay' => 4,
            ],
            $data['total'],
        );
        static::assertSame(
            [
                [
                    'month' => '2026-01',
                    'trips' => 6,
                    'problems' => 4,
                    'canceled' => 1,
                    'problemRate' => 66.7,
                    'cancelRate' => 16.7,
                    'avgDelay' => 5.4,
                ],
                [
                    'month' => '2026-06',
                    'trips' => 2,
                    'problems' => 0,
                    'canceled' => 0,
                    'problemRate' => 0,
                    'cancelRate' => 0,
                    'avgDelay' => 0.5,
                ],
                [
                    'month' => '2026-12',
                    'trips' => 3,
                    'problems' => 1,
                    'canceled' => 0,
                    'problemRate' => 33.3,
                    'cancelRate' => 0,
                    'avgDelay' => 4,
                ],
            ],
            $data['months'],
        );
        // 5.1. and 6.1. both have two problems; 5.1. wins by its cancellation
        static::assertSame(
            [
                'date' => '2026-01-05',
                'trips' => 3,
                'problems' => 2,
                'canceled' => 1,
                'problemRate' => 66.7,
                'cancelRate' => 33.3,
                'avgDelay' => 5,
            ],
            $data['worstDay'],
        );
        static::assertSame(365 - 5, count($data['gaps']));
        static::assertSame(
            ['2026-01-01', '2026-01-02', '2026-01-03', '2026-01-04', '2026-01-07'],
            array_slice($data['gaps'], 0, 5),
        );
    }

    public function testReviewNamesTheBestAndWorstTrainAndTheTrainTypes(): void
    {
        $this->seedYear();

        $data = $this->review('2026', '2027-01-06 10:00:00');

        /** @var array{best: array{train: array{time: string}, problemRate: float}, worst: array{train: array{time: string}, problemRate: float}} $trains */
        $trains = $data['trains'];
        static::assertSame('07:37', $trains['best']['train']['time']);
        static::assertEqualsWithDelta(0.0, $trains['best']['problemRate'], 0.01);
        // 08:04 Memmingen: two trips, both problems
        static::assertSame('08:04', $trains['worst']['train']['time']);
        static::assertEqualsWithDelta(100.0, $trains['worst']['problemRate'], 0.01);
        static::assertSame(1, $data['minTrips']);
        static::assertSame(
            [
                'augsburg' => [
                    [
                        'type' => 'BRB',
                        'trips' => 4,
                        'problems' => 0,
                        'canceled' => 0,
                        'problemRate' => 0,
                        'cancelRate' => 0,
                        'avgDelay' => 0.8,
                    ],
                    [
                        'type' => 'RE',
                        'trips' => 5,
                        'problems' => 3,
                        'canceled' => 0,
                        'problemRate' => 60,
                        'cancelRate' => 0,
                        'avgDelay' => 5.8,
                    ],
                ],
                'sued' => [
                    [
                        'type' => 'RE',
                        'trips' => 2,
                        'problems' => 2,
                        'canceled' => 1,
                        'problemRate' => 100,
                        'cancelRate' => 50,
                        'avgDelay' => 8,
                    ],
                ],
            ],
            $data['compare'],
        );
    }

    public function testTrainsNeedTheMinimumOfTrips(): void
    {
        $this->seedYear();
        $clock = new MockClock(new DateTimeImmutable('2027-01-06 10:00:00', new DateTimeZone('UTC')));

        $review = new YearReview($this->yearTrips(), $this->trainRepository(), $clock, 'Europe/Berlin', 3)->of(2026);

        static::assertNotNull($review);
        /** @var array{best: array{train: array{time: string}}, worst: array{train: array{time: string}}} $trains */
        $trains = $review['trains'];
        // Only the 07:00 (five trips) and the 07:37 (four trips) count, not the 08:04 (two)
        static::assertSame('07:37', $trains['best']['train']['time']);
        static::assertSame('07:00', $trains['worst']['train']['time']);
    }

    public function testYearsWithoutJanuaryAreUnknown(): void
    {
        $this->seedYear();
        self::mockTime(new DateTimeImmutable('2027-01-06 10:00:00', new DateTimeZone('UTC')));

        $this->client->request('GET', '/api/review/2025');
        static::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/review/2031');
        static::assertResponseStatusCodeSame(404);
    }

    public function testReleasedYearsKnowWhichAreReady(): void
    {
        $this->seedYear();

        $before = new YearReview(
            $this->yearTrips(),
            $this->trainRepository(),
            new MockClock(new DateTimeImmutable('2026-12-22 10:00:00')),
            'Europe/Berlin',
            1,
        );
        $after = new YearReview(
            $this->yearTrips(),
            $this->trainRepository(),
            new MockClock(new DateTimeImmutable('2027-01-06 10:00:00')),
            'Europe/Berlin',
            1,
        );

        static::assertSame([], $before->released());
        static::assertSame([2026], $after->released());
    }
}
