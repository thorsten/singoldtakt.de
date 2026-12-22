<?php

declare(strict_types=1);

namespace App\Tests\Functional\Archive;

use App\Entity\ArchiveStop;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Archive import through the endpoint and the command, with real rows of the archive (tests/Fixtures/archive).
 */
final class ArchiveImportTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string FIXTURE = __DIR__ . '/../../Fixtures/archive/real-rows.json';

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::mockTime(new \DateTimeImmutable('2026-12-21 20:00:00', new \DateTimeZone('UTC')));
    }

    /**
     * @return array<string, mixed>
     */
    private function post(string $body, string $authorization = 'Bearer test-import-token'): array
    {
        $this->client->request(
            'POST',
            '/api/internal/import/archive',
            server: ['HTTP_AUTHORIZATION' => $authorization, 'CONTENT_TYPE' => 'application/json'],
            content: $body,
        );
        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function fixture(): string
    {
        return (string) file_get_contents(self::FIXTURE);
    }

    private function stop(string $id): ArchiveStop
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();
        $stop = $entityManager->find(ArchiveStop::class, $id);
        static::assertInstanceOf(ArchiveStop::class, $stop);

        return $stop;
    }

    public function testImportNeedsTheImportToken(): void
    {
        $this->post($this->fixture(), 'Bearer wrong');

        static::assertResponseStatusCodeSame(401);
    }

    public function testImportStoresRowsInUtc(): void
    {
        $answer = $this->post($this->fixture());

        static::assertResponseIsSuccessful();
        static::assertSame(
            [
                'status' => 'ok',
                'month' => 'mixed',
                'inserted' => 9,
                'updated' => 0,
                'skipped' => 0,
                'message' => null,
                'trips' => 8,
            ],
            $answer,
        );

        // BRB 62793 on 03.11.2025, 20:48 local time (CET) with 8 minutes delay
        $stop = $this->stop('-1073134180640803249-2511032038-2');
        static::assertSame('8005444', $stop->eva);
        static::assertSame('BRB', $stop->trainType);
        static::assertSame('62793', $stop->trainNumber);
        static::assertSame('RB77', $stop->line);
        static::assertSame('Augsburg Hbf', $stop->destination);
        static::assertSame('2025-11-03 19:48', $stop->depPlanned?->format('Y-m-d H:i'));
        static::assertSame('2025-11-03 19:56', $stop->depChanged?->format('Y-m-d H:i'));
        static::assertSame('2025-11-03 19:47', $stop->arrPlanned?->format('Y-m-d H:i'));
        static::assertSame(8, $stop->delayMin);
        static::assertFalse($stop->depCanceled);

        // RE 39544 on 02.09.2026, 08:55 local time (CEST): additional stop of a replacement train
        $summer = $this->stop('-6522061986706604603-2609020841-101');
        static::assertSame('2026-09-02 06:55', $summer->depPlanned?->format('Y-m-d H:i'));
        static::assertTrue($summer->additional);
        static::assertTrue($summer->replacement);

        // BRB 62768 ends here: no departure, arrival cancelled
        $ending = $this->stop('-5929322322241206429-2611021830-6');
        static::assertNull($ending->depPlanned);
        static::assertTrue($ending->arrCanceled);
        static::assertSame('Schwabmünchen', $ending->destination);
    }

    public function testImportingTwiceUpdatesInsteadOfDoubling(): void
    {
        $this->post($this->fixture());
        $answer = $this->post($this->fixture());

        static::assertSame(0, $answer['inserted']);
        static::assertSame(9, $answer['updated']);
    }

    public function testRowsOfOtherStationsAndBrokenRowsAreSkipped(): void
    {
        $answer = $this->post((string) json_encode([
            'month' => '2026-11',
            'rows' => [
                ['id' => 'x-1', 'eva' => '08000261', 'departure_planned_time' => '2026-11-02T08:00'],
                ['id' => 'x-2', 'eva' => '08005444'],
                ['eva' => '08005444', 'departure_planned_time' => '2026-11-02T08:00'],
                'not a row',
                ['id' => 'x-3', 'eva' => '08005444', 'departure_planned_time' => 'kaputt'],
            ],
        ]));

        static::assertResponseStatusCodeSame(422);
        static::assertSame('failed', $answer['status']);
        static::assertSame(5, $answer['skipped']);
        static::assertSame('No usable rows for this station.', $answer['message']);
    }

    public function testRowsOfAugsburgAreStoredWithoutRebuildingTrips(): void
    {
        // Built for the test (Augsburg Hbf is not in tests/Fixtures/archive): same shape as scripts/archive_export.py --hub
        $answer = $this->post((string) json_encode([
            'month' => '2026-11',
            'rows' => [[
                'id' => '111-2611200600-4',
                'eva' => '08000013',
                'train_type' => 'RE',
                'train_number' => '57084',
                'line_number' => 'RE9',
                'final_destination_station' => 'Würzburg Hbf',
                'arrival_planned_time' => '2026-11-20T07:38',
                'departure_planned_time' => '2026-11-20T07:40',
                'origin' => 'München Hbf',
            ]],
        ]));

        static::assertResponseIsSuccessful();
        static::assertSame(1, $answer['inserted']);
        static::assertSame(0, $answer['trips']);
        $stop = $this->stop('111-2611200600-4');
        static::assertSame('8000013', $stop->eva);
        static::assertSame('München Hbf', $stop->origin);
        static::assertSame('111-2611200600', $stop->ride());
    }

    public function testBrokenPayloadsAreRejected(): void
    {
        $this->post('{not json');
        static::assertResponseStatusCodeSame(400);

        $answer = $this->post('{"month": "2026-11"}');
        static::assertResponseStatusCodeSame(422);
        static::assertSame('Payload needs a list "rows".', $answer['message']);
    }

    public function testCommandImportsFiles(): void
    {
        $application = new Application(static::$kernel ?? self::bootKernel());
        $tester = new CommandTester($application->find('app:archive:import'));

        $tester->execute(['files' => [self::FIXTURE]]);
        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('real-rows.json', $tester->getDisplay());

        $failed = $tester->execute(['files' => [__DIR__ . '/missing.json']]);
        static::assertSame(1, $failed);
    }
}
