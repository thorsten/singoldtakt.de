<?php

declare(strict_types=1);

namespace App\Tests\Functional\Archive;

use App\Archive\ArchiveImporter;
use App\Entity\Stop;
use App\History\HistoricStop;
use App\History\StopHistory;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Live wins over the archive, the archive fills the gaps (docs/PLAN.md phase 2). Archive rows are the real rows of
 * tests/Fixtures/archive.
 */
final class StopHistoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string FIXTURE = __DIR__ . '/../../Fixtures/archive/real-rows.json';

    #[Override]
    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(new DateTimeImmutable('2026-12-21 20:00:00', new DateTimeZone('UTC')));

        $importer = static::getContainer()->get(ArchiveImporter::class);
        static::assertInstanceOf(ArchiveImporter::class, $importer);
        /** @var array<array-key, mixed> $payload */
        $payload = json_decode((string) file_get_contents(self::FIXTURE), true);
        static::assertTrue($importer->import($payload)->isSuccess());
    }

    private static function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    /**
     * @return list<HistoricStop>
     */
    private function november(): array
    {
        $history = static::getContainer()->get(StopHistory::class);
        static::assertInstanceOf(StopHistory::class, $history);

        return $history->between(self::utc('2026-11-01 00:00'), self::utc('2026-11-09 00:00'));
    }

    public function testArchiveFillsTheGaps(): void
    {
        $stops = $this->november();

        static::assertSame(
            ['62752', '62781', '62768', '57661', '3287', '98923'],
            array_map(static fn(HistoricStop $stop): ?string => $stop->trainNumber, $stops),
        );
        static::assertSame(
            [HistoricStop::ARCHIVE],
            array_values(array_unique(array_map(static fn(HistoricStop $stop): string => $stop->source, $stops))),
        );
    }

    public function testLiveWinsOverTheArchive(): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        // RE 3287 on 04.11.2026, 21:04 local time, seen by the collector on time
        $live = new Stop('journey-3287', '8005444', self::utc('2026-11-04 20:00'));
        $live->trainType = 'RE';
        $live->trainNumber = '3287';
        $live->destination = 'Augsburg Hbf';
        $live->depPlanned = self::utc('2026-11-04 20:04');
        $live->depChanged = self::utc('2026-11-04 20:05:30');
        $entityManager->persist($live);
        $entityManager->flush();

        $stops = $this->november();
        $re3287 = array_values(array_filter(
            $stops,
            static fn(HistoricStop $stop): bool => '3287' === $stop->trainNumber,
        ));

        static::assertCount(6, $stops);
        static::assertCount(1, $re3287);
        static::assertSame(HistoricStop::LIVE, $re3287[0]->source);
        static::assertSame(1, $re3287[0]->delayMin);
    }

    public function testCheckCommandRecountsTheMonths(): void
    {
        $tester = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('app:history:check'));

        $tester->execute(['--from' => '2025-11', '--until' => '2026-11', '--min-trips' => '1']);

        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        // 9 rows, the two parts of 21:04 on 04.11.2026 are one trip
        static::assertStringContainsString('2025-11 bis 2026-11: 8 Fahrten', $display);
        static::assertStringContainsString('Augsburg RE', $display);
        static::assertStringContainsString('21:04 RE Augsburg Hbf', $display);

        static::assertSame(2, $tester->execute(['--from' => '2026-13']));
        static::assertSame(2, $tester->execute(['--from' => '2026-11', '--until' => '2026-10']));
    }

    public function testCheckCommandDefaultsToThePreviousMonth(): void
    {
        $tester = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('app:history:check'));

        $tester->execute([]);

        static::assertStringContainsString('2025-11 bis 2026-11: 8 Fahrten', $tester->getDisplay());
    }
}
