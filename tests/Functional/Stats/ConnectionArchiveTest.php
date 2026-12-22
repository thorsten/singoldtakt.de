<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Archive\ArchiveRowMapper;
use App\Entity\ArchiveStop;
use App\Entity\Stop;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * /api/connections from the archive, for the days before the collector at Augsburg started. The rows of Schwabmünchen
 * are real rows of 20.11.2026 (bahn.duckdb, table smue). The rows of Augsburg Hbf are built for the test: the local
 * pre-analysis has no Augsburg rows. They carry the ride of the real trains, the times are made up.
 */
final class ConnectionArchiveTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;

        foreach ([...self::home(), ...self::hub()] as $row) {
            $this->archive($row);
        }
        $this->entityManager->flush();
    }

    /**
     * Real rows of Schwabmünchen, 20.11.2026, local time.
     *
     * @return list<array<string, mixed>>
     */
    private static function home(): array
    {
        return [
            [
                'id' => '7230802329725006915-2611200503-8',
                'eva' => '08005444',
                'train_type' => 'RE',
                'train_number' => '57501',
                'line_number' => 'RE71',
                'final_destination_station' => 'Augsburg Hbf',
                'arrival_planned_time' => '2026-11-20T06:01',
                'arrival_change_time' => '2026-11-20T06:03',
                'departure_planned_time' => '2026-11-20T06:02',
                'departure_change_time' => '2026-11-20T06:04',
            ],
            [
                'id' => '6205427057068761845-2611200450-13',
                'eva' => '08005444',
                'train_type' => 'BRB',
                'train_number' => '62723',
                'line_number' => 'RB77',
                'final_destination_station' => 'Augsburg Hbf',
                'arrival_planned_time' => '2026-11-20T06:17',
                'arrival_change_time' => '2026-11-20T06:17',
                'departure_planned_time' => '2026-11-20T06:17',
                'departure_change_time' => '2026-11-20T06:17',
            ],
            [
                'id' => '8863608695642214071-2611200608-3',
                'eva' => '08005444',
                'train_type' => 'RE',
                'train_number' => '57402',
                'line_number' => 'RE79',
                'final_destination_station' => 'Kempten(Allgäu)Hbf',
                'arrival_planned_time' => '2026-11-20T06:25',
                'arrival_change_time' => '2026-11-20T06:37',
                'departure_planned_time' => '2026-11-20T06:26',
                'departure_change_time' => '2026-11-20T06:38',
            ],
        ];
    }

    /**
     * Built for the test: Augsburg Hbf, 20.11.2026, local time. Fields: id, type, number, line, destination, planned
     * and actual arrival, planned and actual departure, origin.
     */
    private const array HUB = [
        // RE 57501 arrives 06:20, two minutes late; BRB 62723 arrives 06:35, eight minutes late
        '7230802329725006915-2611200503-12|RE|57501|RE71|Augsburg Hbf|06:20|06:22|||',
        '6205427057068761845-2611200450-17|BRB|62723|RB77|Augsburg Hbf|06:35|06:43|||',
        // To München at 06:27, 06:41 and 06:55
        '901-2611200500-5|ARV|57080|RE9|München Hbf|06:25||06:27|06:27|',
        '902-2611200510-5|ARV|57082|RE9|München Hbf|06:39||06:41|06:41|',
        '903-2611200520-5|ARV|57182|RE80|München Hbf|06:53||06:55|06:55|',
        // From München, arrives 05:58; RE 57402 starts in Augsburg at 06:08 towards Schwabmünchen
        '904-2611200520-4|ARV|57081|RE9|Ulm Hbf|05:58|05:58|06:00|06:00|München Hbf',
        '8863608695642214071-2611200608-1|RE|57402|RE79|Kempten(Allgäu)Hbf|||06:08|06:08|',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    private static function hub(): array
    {
        $time = static fn(string $value): ?string => '' === $value ? null : '2026-11-20T' . $value;

        return array_map(
            /** @return array<string, mixed> */
            static function (string $line) use ($time): array {
                [$id, $type, $number, $train, $destination, $arr, $arrChanged, $dep, $depChanged, $origin] = explode(
                    '|',
                    $line,
                );

                return [
                    'id' => $id,
                    'eva' => '08000013',
                    'train_type' => $type,
                    'train_number' => $number,
                    'line_number' => $train,
                    'final_destination_station' => $destination,
                    'arrival_planned_time' => $time($arr),
                    'arrival_change_time' => $time($arrChanged),
                    'departure_planned_time' => $time($dep),
                    'departure_change_time' => $time($depChanged),
                    'origin' => '' === $origin ? null : $origin,
                ];
            },
            self::HUB,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function archive(array $row): void
    {
        $mapper = static::getContainer()->get(ArchiveRowMapper::class);
        static::assertInstanceOf(ArchiveRowMapper::class, $mapper);
        $id = ArchiveRowMapper::id($row);
        static::assertNotNull($id);
        $stop = new ArchiveStop($id, new DateTimeImmutable('2026-12-05'));
        $mapper->apply($stop, $row, new DateTimeImmutable('2026-12-05'));
        $this->entityManager->persist($stop);
    }

    /**
     * @return array{hin: list<array<string, mixed>>, rueck: list<array<string, mixed>>}
     */
    private function directions(): array
    {
        self::mockTime(new DateTimeImmutable('2026-11-20 12:00', new DateTimeZone('UTC')));
        $this->client->request('GET', '/api/connections');
        static::assertResponseIsSuccessful();
        /** @var array{hubs: list<array{directions: array{hin: list<array<string, mixed>>, rueck: list<array<string, mixed>>}}>} $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return $data['hubs'][0]['directions'];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<mixed>
     */
    private static function feederTimes(array $rows): array
    {
        return array_map(static fn(array $row): mixed => is_array($row['feeder'])
            ? $row['feeder']['time'] ?? null
            : null, $rows);
    }

    public function testEvaluatesTheChangesOfTheArchive(): void
    {
        $directions = $this->directions();

        static::assertSame(['06:02', '06:17'], self::feederTimes($directions['hin']));
        [$re, $brb] = $directions['hin'];
        static::assertSame('57080', $re['connection']['number'] ?? null);
        static::assertSame(1, $re['reached']);
        // BRB 62723 reaches Augsburg at 06:43: the 06:41 is gone, the 06:55 is 14 minutes later
        static::assertSame('57082', $brb['connection']['number'] ?? null);
        static::assertSame(1, $brb['missed']);
        static::assertSame(14, $brb['avgWait']);

        static::assertCount(1, $directions['rueck']);
        static::assertSame('05:58', $directions['rueck'][0]['feeder']['time'] ?? null);
        static::assertSame('München Hbf', $directions['rueck'][0]['feeder']['origin'] ?? null);
        static::assertSame('57402', $directions['rueck'][0]['connection']['number'] ?? null);
        static::assertSame(1, $directions['rueck'][0]['reached']);
    }

    public function testTheCollectorTakesOverFromItsFirstStop(): void
    {
        // The collector at Augsburg saw its first stop at 06:30 local time: later changes no longer come from the archive
        $live = new Stop('8000013:live', '8000013', new DateTimeImmutable('2026-11-20 05:30'));
        $live->depPlanned = new DateTimeImmutable('2026-11-20 05:30', new DateTimeZone('UTC'));
        $this->entityManager->persist($live);
        $this->entityManager->flush();

        $directions = $this->directions();

        static::assertSame(['06:02'], self::feederTimes($directions['hin']));
        static::assertCount(1, $directions['rueck']);
    }
}
