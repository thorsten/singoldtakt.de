<?php

declare(strict_types=1);

namespace App\Tests\Functional\Timetable;

use App\Entity\FetchLog;
use App\Entity\RawChange;
use App\Entity\Stop;
use App\Timetable\OpenBoardsClient;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Collector, cron endpoint and command against the test database. The API is replaced by a stub that answers with
 * the synthetic examples from tests/Fixtures/openboards.
 */
final class CollectorTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string FIXTURES = __DIR__ . '/../../Fixtures/openboards/';

    private KernelBrowser $client;

    /** @var list<array{path: string, body: array<array-key, mixed>}> */
    private array $requested = [];

    /** @var array<string, array{status: int, body: string}> answers by path */
    private array $answers = [];

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Keep the stub below for every request of a test
        $this->client->disableReboot();
        // 21.12.2026, 07:05 in Schwabmünchen
        self::mockTime(new \DateTimeImmutable('2026-12-21 06:05:00', new \DateTimeZone('UTC')));

        $cache = static::getContainer()->get('cache.monitoring');
        static::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();

        $this->answers = [
            '/departures' => [
                'status' => 200,
                'body' => (string) file_get_contents(self::FIXTURES . 'synthetic-departures.json'),
            ],
            '/arrivals' => [
                'status' => 200,
                'body' => (string) file_get_contents(self::FIXTURES . 'synthetic-arrivals.json'),
            ],
        ];
        $stub = $this->createStub(OpenBoardsClient::class);
        $stub->method('post')->willReturnCallback(function (string $path, array $body): array {
            $this->requested[] = ['path' => $path, 'body' => $body];

            return $this->answers[$path] ?? ['status' => 404, 'body' => ''];
        });
        static::getContainer()->set(OpenBoardsClient::class, $stub);
    }

    /**
     * @return array<array-key, mixed> body of the first request since the last reset
     */
    private function firstBody(): array
    {
        return $this->requested[0]['body'] ?? [];
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function stop(string $id): Stop
    {
        $stop = $this->entityManager()->find(Stop::class, $id);
        static::assertInstanceOf(Stop::class, $stop);

        return $stop;
    }

    public function testCronEndpointNeedsTheToken(): void
    {
        $this->client->request('GET', '/api/internal/cron/timetable?token=wrong');

        static::assertResponseStatusCodeSame(401);
        static::assertSame([], $this->requested);
    }

    public function testCronRunStoresPlanAndChanges(): void
    {
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');

        static::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        static::assertSame('ok', $data['status']);
        static::assertFalse($data['stale']);

        // Departure and arrival board, three hours back to three hours ahead
        static::assertSame(['/departures', '/arrivals'], array_column($this->requested, 'path'));
        static::assertSame(
            [
                'stopPlaceOrStation' => ['evaNumbers' => ['8005444'], 'boardConfigurations' => ['NONE']],
                'timeWindow' => ['timeStart' => '2026-12-21T03:05:00+00:00', 'timeEnd' => '2026-12-21T09:05:00+00:00'],
                'maxEntriesPerTransportType' => 50,
                'maxViaStops' => 0,
                'languages' => ['deu'],
                'sortBy' => 'TIME_SCHEDULE',
            ],
            $this->requested[0]['body'],
        );

        // Departure and arrival of the same journey end up in one row
        $re = $this->stop('syn-journey-1');
        static::assertSame('RE', $re->trainType);
        static::assertSame('Beispielstadt Hbf', $re->destination);
        static::assertSame('2026-12-21 06:00', $re->depPlanned?->format('Y-m-d H:i'));
        static::assertSame('2026-12-21 06:12', $re->depChanged?->format('Y-m-d H:i'));
        static::assertSame('2026-12-21 06:11', $re->arrChanged?->format('Y-m-d H:i'));
        static::assertSame('REAL', $re->arrTimeType);
        static::assertSame('3', $re->platformChanged);
        static::assertSame('c', $this->stop('syn-journey-2')->depStatus);
        static::assertSame('Schwabmünchen', $this->stop('syn-journey-3')->destination);

        $logs = $this->entityManager()->getRepository(FetchLog::class)->findAll();
        static::assertCount(2, $logs);
        $raw = $this->entityManager()->getRepository(RawChange::class)->findAll();
        static::assertCount(2, $raw);
        static::assertSame('/departures', $raw[0]->endpoint);
        static::assertStringContainsString('syn-journey-1', $raw[0]->body());
        static::assertEmailCount(0);
    }

    public function testFirstRunOfTheDayDeletesOldRawAnswers(): void
    {
        $entityManager = $this->entityManager();
        $utc = new \DateTimeZone('UTC');
        // 30 days are kept: 21.11.2026, 06:05 is the limit
        $entityManager->persist(
            new RawChange(
                new \DateTimeImmutable('2026-11-21 06:04', $utc),
                '8005444',
                '/departures',
                (string) gzcompress('alt'),
            ),
        );
        $entityManager->persist(
            new RawChange(
                new \DateTimeImmutable('2026-11-21 06:06', $utc),
                '8005444',
                '/departures',
                (string) gzcompress('neu'),
            ),
        );
        $entityManager->flush();

        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $first = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $second = json_decode((string) $this->client->getResponse()->getContent(), true);

        static::assertSame(1, $first['stats']['pruned']);
        static::assertNull($second['stats']);
        $entityManager->clear();
        $bodies = array_map(
            static fn(RawChange $raw): string => $raw->body(),
            $entityManager->getRepository(RawChange::class)->findAll(),
        );
        static::assertContains('neu', $bodies);
        static::assertNotContains('alt', $bodies);
        // The kept answer and four new ones: two runs with two boards each
        static::assertCount(5, $bodies);
    }

    public function testRunningTwiceKeepsOneRowPerStop(): void
    {
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');

        static::assertResponseIsSuccessful();
        static::assertCount(4, $this->entityManager()->getRepository(Stop::class)->findAll());
        static::assertCount(4, $this->entityManager()->getRepository(FetchLog::class)->findAll());
    }

    public function testFailingChangesAreLoggedAndTriggerOneWarning(): void
    {
        $this->answers['/departures'] = ['status' => 0, 'body' => ''];

        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        static::assertResponseIsSuccessful();
        static::assertSame('stale', $data['status']);
        static::assertSame(0, $data['results'][0]['status']);
        // Only the arrival board answered
        static::assertCount(1, $this->entityManager()->getRepository(RawChange::class)->findAll());
        static::assertEmailCount(1);
        $email = static::getMailerMessage();
        static::assertNotNull($email);
        static::assertEmailSubjectContains($email, 'Sammler veraltet');
        static::assertEmailTextBodyContains($email, 'noch keinen erfolgreichen Abruf');

        // Throttled: no second mail for the same problem
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        static::assertEmailCount(1);
    }

    public function testWarningNamesTheLastSuccess(): void
    {
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        self::mockTime(new \DateTimeImmutable('2026-12-21 06:40:00', new \DateTimeZone('UTC')));
        $this->answers['/departures'] = ['status' => 503, 'body' => ''];

        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');

        static::assertEmailCount(1);
        $email = static::getMailerMessage();
        static::assertNotNull($email);
        static::assertEmailTextBodyContains($email, 'Letzter erfolgreicher Abruf: 21.12.2026 07:05 Uhr');
    }

    public function testMetaReportsTheCollector(): void
    {
        $this->client->request('GET', '/api/meta');
        $before = json_decode((string) $this->client->getResponse()->getContent(), true);
        static::assertNull($before['collector']['lastSuccess']);
        static::assertTrue($before['collector']['stale']);

        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $this->client->request('GET', '/api/meta');
        $after = json_decode((string) $this->client->getResponse()->getContent(), true);

        static::assertSame('2026-12-21T06:05:00+00:00', $after['collector']['lastSuccess']);
        static::assertFalse($after['collector']['stale']);
        static::assertSame(30, $after['collector']['staleAfterMinutes']);
    }

    public function testCommandCollectsAndReportsFailure(): void
    {
        $kernel = $this->client->getKernel();
        $tester = new CommandTester(new Application($kernel)->find('app:timetable:collect'));

        static::assertSame(0, $tester->execute([]));
        static::assertStringContainsString('REGIONAL_TRAIN', $tester->getDisplay());

        $this->answers['/departures'] = ['status' => 401, 'body' => ''];
        self::mockTime(new \DateTimeImmutable('2026-12-21 07:00:00', new \DateTimeZone('UTC')));
        static::assertSame(1, $tester->execute([]));
        static::assertStringContainsString('Warnmail', $tester->getDisplay());
    }

    public function testCommandClosesAGapInSixHourSteps(): void
    {
        $tester = new CommandTester(new Application($this->client->getKernel())->find('app:timetable:collect'));

        static::assertSame(0, $tester->execute([
            '--from' => '2026-12-20T00:00:00+00:00',
            '--until' => '2026-12-20T09:00:00+00:00',
        ]));
        $windows = array_map(
            static fn(array $request): mixed => $request['body']['timeWindow'] ?? null,
            array_values(array_filter(
                $this->requested,
                static fn(array $request): bool => '/departures' === $request['path'],
            )),
        );
        static::assertSame(
            [
                ['timeStart' => '2026-12-20T00:00:00+00:00', 'timeEnd' => '2026-12-20T06:00:00+00:00'],
                ['timeStart' => '2026-12-20T06:00:00+00:00', 'timeEnd' => '2026-12-20T09:00:00+00:00'],
            ],
            $windows,
        );

        $this->answers['/arrivals'] = ['status' => 500, 'body' => ''];
        static::assertSame(1, $tester->execute([
            '--from' => '2026-12-20T00:00:00+00:00',
            '--until' => '2026-12-20T01:00:00+00:00',
        ]));
        static::assertSame(2, $tester->execute(['--from' => 'gestern früh']));
    }

    public function testFetchSamplesWritesFiles(): void
    {
        $directory = sys_get_temp_dir() . '/singoldtakt-samples-' . bin2hex(random_bytes(4));
        $tester = new CommandTester(new Application($this->client->getKernel())->find('app:timetable:fetch-samples'));

        static::assertSame(0, $tester->execute(['directory' => $directory, 'eva' => '8005444']));
        $files = glob($directory . '/*.json');
        static::assertIsArray($files);
        static::assertCount(2, $files);
        static::assertSame(['8005444'], $this->requested[0]['body']['stopPlaceOrStation']['evaNumbers'] ?? null);
        static::assertArrayNotHasKey('transportTypes', $this->requested[0]['body']);

        // Augsburg Hbf, only regional trains, with all via stops
        $this->requested = [];
        $tester->execute([
            'directory' => $directory,
            'eva' => '8000013',
            '--types' => 'REGIONAL_TRAIN, CITY_TRAIN',
            '--via' => '30',
        ]);
        $body = $this->firstBody();
        static::assertSame(['REGIONAL_TRAIN', 'CITY_TRAIN'], $body['transportTypes'] ?? null);
        static::assertSame(30, $body['maxViaStops'] ?? null);
        $augsburg = glob($directory . '/*8000013*.json');
        static::assertIsArray($augsburg);
        array_map(unlink(...), $augsburg);
        static::assertCount(0, $this->entityManager()->getRepository(Stop::class)->findAll());

        $this->answers['/arrivals'] = ['status' => 403, 'body' => 'Not registered to plan'];
        static::assertSame(1, $tester->execute(['directory' => $directory]));

        $written = glob($directory . '/*.json');
        static::assertIsArray($written);
        array_map(unlink(...), $written);
        rmdir($directory);
    }
}
