<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Entity\FetchLog;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Status of the collector: requests per day and gaps, built from fetch_log entries written in the test.
 */
final class StatusTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        // 21.12.2026, 21:00 in Schwabmünchen
        self::mockTime(new DateTimeImmutable('2026-12-21 20:00:00', new DateTimeZone('UTC')));
    }

    /**
     * @param list<array{0: string, 1: string, 2: int}> $logs time (UTC), endpoint, status
     */
    private function log(array $logs): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        foreach ($logs as [$time, $endpoint, $status]) {
            $entityManager->persist(
                new FetchLog(new DateTimeImmutable($time, new DateTimeZone('UTC')), $endpoint, $status),
            );
        }
        $entityManager->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchStatus(): array
    {
        $this->client->request('GET', '/api/status');
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testCountsRequestsAndFindsGaps(): void
    {
        $this->log([
            ['2026-12-20 22:30', '/departures', 200],
            ['2026-12-21 19:00', '/departures', 200],
            ['2026-12-21 19:00', '/arrivals',   200],
            ['2026-12-21 19:05', '/departures', 200],
            ['2026-12-21 19:20', '/departures', 502],
            ['2026-12-21 19:40', '/departures', 200],
            ['2026-12-21 19:45', '/departures', 200],
        ]);

        $data = $this->fetchStatus();

        static::assertSame('2026-12-21T19:45:00+00:00', $data['collector']['lastSuccess'] ?? null);
        static::assertFalse($data['collector']['stale'] ?? true);
        /** @var list<array{date: string, requests: int, ok: int, failed: int}> $days */
        $days = $data['days'];
        static::assertCount(14, $days);
        // Local days: 22:30 UTC on 20.12. is 23:30 in Schwabmünchen, still the 20th
        static::assertSame(['date' => '2026-12-21', 'requests' => 6, 'ok' => 5, 'failed' => 1], $days[0]);
        static::assertSame(['date' => '2026-12-20', 'requests' => 1, 'ok' => 1, 'failed' => 0], $days[1]);
        static::assertSame('2026-12-08', $days[13]['date']);

        // 22:30 to 19:00 and 19:05 to 19:40; 19:45 to now (15 minutes) is not a gap yet
        static::assertSame(
            [
                ['from' => '2026-12-21T19:05:00+00:00', 'until' => '2026-12-21T19:40:00+00:00', 'minutes' => 35],
                ['from' => '2026-12-20T22:30:00+00:00', 'until' => '2026-12-21T19:00:00+00:00', 'minutes' => 1230],
            ],
            $data['gaps'],
        );
        static::assertNull($data['archiveUntil']);
        static::assertSame(15, $data['gapMinutes']);
    }

    public function testAnOpenGapRunsUntilNow(): void
    {
        $this->log([['2026-12-21 19:00', '/departures', 200]]);

        $data = $this->fetchStatus();

        static::assertTrue($data['collector']['stale'] ?? false);
        static::assertSame([['from' => '2026-12-21T19:00:00+00:00', 'until' => null, 'minutes' => 60]], $data['gaps']);
    }

    public function testArchiveReach(): void
    {
        $this->client->request(
            'POST',
            '/api/internal/import/archive',
            server: ['HTTP_AUTHORIZATION' => 'Bearer test-import-token', 'CONTENT_TYPE' => 'application/json'],
            content: (string) file_get_contents(__DIR__ . '/../../Fixtures/archive/real-rows.json'),
        );

        $data = $this->fetchStatus();

        // Latest real row: BRB 98923 on 08.11.2026
        static::assertSame('2026-11-08', $data['archiveUntil']);
        static::assertSame([], $data['gaps']);
        static::assertSame(['from' => '2025-11-03', 'until' => '2026-11-08'], $data['period']);
    }
}
