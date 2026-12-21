<?php

declare(strict_types=1);

namespace App\Tests\Functional\Timetable;

use App\Entity\FetchLog;
use App\Entity\RawChange;
use App\Entity\Stop;
use App\Timetable\TimetableClient;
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
 * the synthetic examples from tests/Fixtures/timetables.
 */
final class CollectorTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string FIXTURES = __DIR__ . '/../../Fixtures/timetables/';

    private KernelBrowser $client;

    /** @var list<string> */
    private array $requested = [];

    /** @var array<string, array{status: int, body: string}> answers by path prefix */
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
            '/plan/08005444/261221/07' => [
                'status' => 200,
                'body' => (string) file_get_contents(self::FIXTURES . 'synthetic-plan.xml'),
            ],
            '/plan/' => ['status' => 200, 'body' => '<timetable station="Schwabmünchen"/>'],
            '/fchg/' => ['status' => 200, 'body' => (string) file_get_contents(self::FIXTURES . 'synthetic-fchg.xml')],
        ];
        $stub = $this->createStub(TimetableClient::class);
        $stub->method('get')->willReturnCallback(function (string $path): array {
            $this->requested[] = $path;
            foreach ($this->answers as $prefix => $answer) {
                if (str_starts_with($path, $prefix)) {
                    return $answer;
                }
            }

            return ['status' => 404, 'body' => ''];
        });
        static::getContainer()->set(TimetableClient::class, $stub);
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

        // One hour back to five hours ahead, then all changes
        static::assertSame(
            [
                '/plan/08005444/261221/06',
                '/plan/08005444/261221/07',
                '/plan/08005444/261221/08',
                '/plan/08005444/261221/09',
                '/plan/08005444/261221/10',
                '/plan/08005444/261221/11',
                '/plan/08005444/261221/12',
                '/fchg/08005444',
            ],
            $this->requested,
        );

        $re = $this->stop('-1000000000000000001-2612210700-5');
        static::assertSame('RE', $re->trainType);
        static::assertSame('Augsburg Hbf', $re->destination);
        static::assertSame('2026-12-21 06:00', $re->depPlanned?->format('Y-m-d H:i'));
        static::assertSame('2026-12-21 06:12', $re->depChanged?->format('Y-m-d H:i'));
        static::assertSame('3', $re->platformChanged);
        static::assertSame('c', $this->stop('-1000000000000000002-2612210737-3')->depStatus);
        static::assertSame('Schwabmünchen', $this->stop('-1000000000000000003-2612210745-7')->destination);

        $logs = $this->entityManager()->getRepository(FetchLog::class)->findAll();
        static::assertCount(8, $logs);
        $raw = $this->entityManager()->getRepository(RawChange::class)->findAll();
        static::assertCount(1, $raw);
        static::assertStringContainsString('2612210712', $raw[0]->body());
        static::assertEmailCount(0);
    }

    public function testRunningTwiceKeepsOneRowPerStop(): void
    {
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');

        static::assertResponseIsSuccessful();
        static::assertCount(4, $this->entityManager()->getRepository(Stop::class)->findAll());
        static::assertCount(16, $this->entityManager()->getRepository(FetchLog::class)->findAll());
    }

    public function testFailingChangesAreLoggedAndTriggerOneWarning(): void
    {
        $this->answers = ['/fchg/' => ['status' => 0, 'body' => '']] + $this->answers;

        $this->client->request('GET', '/api/internal/cron/timetable?token=test-cron-token');
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        static::assertResponseIsSuccessful();
        static::assertSame('stale', $data['status']);
        static::assertSame(0, $data['results'][7]['status']);
        static::assertCount(0, $this->entityManager()->getRepository(RawChange::class)->findAll());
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
        $this->answers = ['/fchg/' => ['status' => 503, 'body' => '']] + $this->answers;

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
        static::assertStringContainsString('/fchg/08005444', $tester->getDisplay());

        $this->answers = ['/fchg/' => ['status' => 401, 'body' => '']] + $this->answers;
        self::mockTime(new \DateTimeImmutable('2026-12-21 07:00:00', new \DateTimeZone('UTC')));
        static::assertSame(1, $tester->execute([]));
        static::assertStringContainsString('Warnmail', $tester->getDisplay());
    }

    public function testFetchSamplesWritesFiles(): void
    {
        $directory = sys_get_temp_dir() . '/singoldtakt-samples-' . bin2hex(random_bytes(4));
        $tester = new CommandTester(new Application($this->client->getKernel())->find('app:timetable:fetch-samples'));

        // /rchg is unknown to the stub: answers 404, the command fails but still writes every file
        static::assertSame(1, $tester->execute(['directory' => $directory, 'eva' => '8005444']));
        $files = glob($directory . '/*.xml');
        static::assertIsArray($files);
        static::assertCount(4, $files);
        static::assertContains('/plan/8005444/261221/07', $this->requested);
        static::assertContains('/plan/8005444/261221/08', $this->requested);
        static::assertCount(0, $this->entityManager()->getRepository(Stop::class)->findAll());

        array_map(unlink(...), $files);
        rmdir($directory);
    }
}
