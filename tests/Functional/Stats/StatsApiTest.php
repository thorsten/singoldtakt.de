<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Entity\Stop;
use App\Entity\Train;
use App\Stats\StatsUpdater;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Trips, train recognition, train_stats and the read API, built from the real archive rows of tests/Fixtures/archive
 * (imported through the endpoint, which rebuilds the statistics). In the test environment a train needs one trip.
 */
final class StatsApiTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string FIXTURE = __DIR__ . '/../../Fixtures/archive/real-rows.json';

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        // 21.12.2026, 21:00 in Schwabmünchen
        self::mockTime(new \DateTimeImmutable('2026-12-21 20:00:00', new \DateTimeZone('UTC')));
        $this->client->request(
            'POST',
            '/api/internal/import/archive',
            server: ['HTTP_AUTHORIZATION' => 'Bearer test-import-token', 'CONTENT_TYPE' => 'application/json'],
            content: (string) file_get_contents(self::FIXTURE),
        );
        static::assertResponseIsSuccessful();
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        $this->client->request('GET', $path);
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function trainId(string $time, string $type): int
    {
        $train = $this
            ->entityManager()
            ->getRepository(Train::class)
            ->findOneBy(['localTime' => $time, 'trainType' => $type]);
        static::assertInstanceOf(Train::class, $train);

        return $train->id ?? 0;
    }

    public function testCompareCountsTrainTypesPerDirection(): void
    {
        $data = $this->get('/api/compare');

        static::assertSame(['from' => '2025-11-03', 'until' => '2026-11-08'], $data['period']);
        // To Augsburg: BRB 62793 (8 min), BRB 62781 (cancelled), BRB 98923 (4 min); RE 21:04 (two parts, 8 min); a bus.
        // avgDelay only counts trips that ran: (8 + 4) / 2 for the BRB
        static::assertSame(
            [
                'augsburg' => [
                    [
                        'type' => 'BRB',
                        'trips' => 3,
                        'problems' => 2,
                        'canceled' => 1,
                        'problemRate' => 66.7,
                        'cancelRate' => 33.3,
                        'avgDelay' => 6,
                    ],
                    [
                        'type' => 'Bus',
                        'trips' => 1,
                        'problems' => 0,
                        'canceled' => 0,
                        'problemRate' => 0,
                        'cancelRate' => 0,
                        'avgDelay' => 0,
                    ],
                    [
                        'type' => 'RE',
                        'trips' => 1,
                        'problems' => 1,
                        'canceled' => 0,
                        'problemRate' => 100,
                        'cancelRate' => 0,
                        'avgDelay' => 8,
                    ],
                ],
                'sued' => [
                    [
                        'type' => 'BRB',
                        'trips' => 2,
                        'problems' => 1,
                        'canceled' => 1,
                        'problemRate' => 50,
                        'cancelRate' => 50,
                        'avgDelay' => 0,
                    ],
                    [
                        'type' => 'RE',
                        'trips' => 1,
                        'problems' => 0,
                        'canceled' => 0,
                        'problemRate' => 0,
                        'cancelRate' => 0,
                        'avgDelay' => 0,
                    ],
                ],
            ],
            $data['directions'],
        );
    }

    public function testRankingShowsTrainsThatStillRun(): void
    {
        $data = $this->get('/api/ranking?direction=augsburg');

        // Only trains seen in the last 60 days: 62793 (11/2025) is out
        /** @var list<array{train: array{time: string, type: string}, problemRate: int|float}> $rows */
        $rows = $data['trains'];
        $trains = array_map(
            static fn(array $row): string => $row['train']['time'] . ' ' . $row['train']['type'],
            $rows,
        );
        static::assertSame(1, $data['minTrips']);
        static::assertSame(
            ['18:07 BRB', '21:04 RE'],
            array_slice(
                array_values(array_filter($trains, static fn(string $t): bool => !str_starts_with($t, '09'))),
                0,
                2,
            ),
        );
        static::assertSame('09:48 BRB', end($trains));
        static::assertSame(100, $data['trains'][0]['problemRate']);

        $south = $this->get('/api/ranking?direction=sued&limit=1');
        static::assertCount(1, $south['trains']);
        static::assertSame('18:50', $south['trains'][0]['train']['time']);
        static::assertSame('sued', $south['trains'][0]['train']['direction']);
    }

    public function testTrainDetail(): void
    {
        $id = $this->trainId('21:04', 'RE');
        $data = $this->get('/api/trains/' . $id);

        static::assertSame(['57661', '3287'], $data['train']['numbers']);
        static::assertSame(1, $data['total']['trips']);
        static::assertSame(
            [[
                'weekday' => 3,
                'trips' => 1,
                'problems' => 1,
                'canceled' => 0,
                'problemRate' => 100,
                'cancelRate' => 0,
                'avgDelay' => 8,
            ]],
            $data['weekdays'],
        );
        static::assertSame('2026-11', $data['months'][0]['month']);
        static::assertSame(
            [[
                'date' => '2026-11-04',
                'planned' => '2026-11-04T20:04:00+00:00',
                'delayMin' => 8,
                'canceled' => false,
                'problem' => true,
                'parts' => 2,
                'source' => 'archive',
            ]],
            $data['recent'],
        );

        // One trip that ran, 8 minutes late; in the test environment one trip is enough for the percentiles
        static::assertSame(
            [
                'running' => 1,
                'canceled' => 0,
                'minTrips' => 1,
                'percentiles' => ['p50' => 8, 'p80' => 8, 'p90' => 8],
                'classes' => [
                    ['class' => 'punctual', 'trips' => 0, 'rate' => 0],
                    ['class' => '6-10', 'trips' => 1, 'rate' => 100],
                    ['class' => '11-15', 'trips' => 0, 'rate' => 0],
                    ['class' => '16-30', 'trips' => 0, 'rate' => 0],
                    ['class' => '31+', 'trips' => 0, 'rate' => 0],
                    ['class' => 'canceled', 'trips' => 0, 'rate' => 0],
                ],
            ],
            $data['buffer'],
        );

        $this->client->request('GET', '/api/trains/999999');
        static::assertResponseStatusCodeSame(404);
    }

    public function testStationMonthsAndHours(): void
    {
        $months = $this->get('/api/station/months');
        static::assertSame(8, $months['total']['trips']);
        static::assertSame(['2025-11', '2026-09', '2026-11'], array_column($months['rows'], 'month'));
        static::assertSame(2, $months['rows'][0]['trips']);

        $hours = $this->get('/api/station/hours');
        static::assertSame([8, 9, 16, 18, 20, 21], array_column($hours['rows'], 'hour'));
        static::assertStringContainsString(
            'max-age=300',
            (string) $this->client->getResponse()->headers->get('Cache-Control'),
        );
    }

    public function testBoardShowsLiveStatusAndHistory(): void
    {
        $entityManager = $this->entityManager();
        $now = new \DateTimeImmutable('2026-12-21 19:00:00', new \DateTimeZone('UTC'));
        $stop = static function (string $id, string $number, string $planned, ?string $changed) use ($now): Stop {
            $stop = new Stop($id, '8005444', $now);
            $stop->trainType = 'RE';
            $stop->trainNumber = $number;
            $stop->destination = 'Augsburg Hbf';
            $stop->line = 'RE79';
            $stop->platformPlanned = '1';
            $stop->depPlanned = new \DateTimeImmutable($planned, new \DateTimeZone('UTC'));
            $stop->depChanged = null === $changed ? null : new \DateTimeImmutable($changed, new \DateTimeZone('UTC'));
            $stop->depTimeType = null === $changed ? 'SCHEDULE' : 'PREVIEW';

            return $stop;
        };
        // RE 3287 at 21:04 local, 6 minutes late; a train that already left; one that left late but not yet; one too far ahead
        $entityManager->persist($stop('a', '3287', '2026-12-21 20:04', '2026-12-21 20:10:30'));
        $entityManager->persist($stop('b', '57000', '2026-12-21 19:30', '2026-12-21 19:40'));
        $late = $stop('c', '57002', '2026-12-21 19:50', '2026-12-21 20:05');
        $late->platformChanged = '2';
        $entityManager->persist($late);
        $entityManager->persist($stop('d', '57004', '2026-12-21 23:30', null));
        $entityManager->flush();

        $data = $this->get('/api/board');

        static::assertSame(['20:50', '21:04'], array_column($data['departures'], 'time'));
        // Rows from before dep_seen_at count with their last update
        static::assertSame('2026-12-21T19:00:00+00:00', $data['collectedAt']);
        /** @var list<array<string, mixed>> $departures */
        $departures = $data['departures'];
        [$first, $second] = $departures;
        static::assertSame('2', $first['platformChanged']);
        static::assertNull($first['history']);
        static::assertSame(6, $second['delayMin']);
        static::assertNull($second['platformChanged']);
        static::assertSame('PREVIEW', $second['timeType']);
        static::assertSame(100, $second['history']['problemRate']);
        static::assertSame($this->trainId('21:04', 'RE'), $second['history']['id']);
    }

    public function testCronRebuildsOncePerDayAndCommandRebuildsMonths(): void
    {
        $application = new Application(static::$kernel ?? self::bootKernel());
        $tester = new CommandTester($application->find('app:stats:rebuild'));

        $tester->execute(['--from' => '2025-11', '--until' => '2026-11']);
        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('8 Fahrten', $tester->getDisplay());

        static::assertSame(2, $tester->execute(['--from' => '2026-11', '--until' => '2026-10']));
        static::assertSame(2, $tester->execute(['--from' => 'gestern']));

        $tester->execute([]);
        static::assertStringContainsString('8 Fahrten', $tester->getDisplay());

        // The first cron run of a day rebuilds yesterday and the day before, later runs of the day do nothing
        $updater = static::getContainer()->get(StatsUpdater::class);
        static::assertInstanceOf(StatsUpdater::class, $updater);
        $cache = static::getContainer()->get('cache.monitoring');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
        static::assertSame(0, $updater->runIfDue()['trips'] ?? null);
        static::assertNull($updater->runIfDue());
        $months = $this->get('/api/station/months');
        static::assertSame(8, $months['total']['trips']);
    }
}
