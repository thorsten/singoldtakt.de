<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Entity\Stop;
use App\Timetable\BoardParser;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * /api/connections with the real evening answers of 21.12.2026 for Schwabmünchen and Augsburg Hbf.
 */
final class ConnectionApiTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string FIXTURES = __DIR__ . '/../../Fixtures/openboards/';

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $parser = new BoardParser();
        $now = new DateTimeImmutable('2026-12-21 21:51', new DateTimeZone('UTC'));
        foreach (['real-evening' => '', 'real-augsburg' => '8000013:'] as $name => $prefix) {
            $byId = [];
            foreach (['departures', 'arrivals'] as $kind) {
                $json = (string) file_get_contents(self::FIXTURES . $name . '-' . $kind . '.json');
                $board = 'departures' === $kind ? $parser->parseDepartures($json) : $parser->parseArrivals($json);
                foreach ($board->stops as $parsed) {
                    $id = $prefix . $parsed->id;
                    $byId[$id] ??= new Stop($id, (string) $parsed->eva, $now);
                    $byId[$id]->merge($parsed, $now);
                    $entityManager->persist($byId[$id]);
                }
            }
        }
        $entityManager->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function connections(string $now): array
    {
        self::mockTime(new DateTimeImmutable($now, new DateTimeZone('UTC')));
        $this->client->request('GET', '/api/connections');
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testCountsTheChangesOfTheEvening(): void
    {
        // 22.12.2026, 01:30 in Schwabmünchen: every change of the evening is settled
        $data = $this->connections('2026-12-22 00:30');

        static::assertSame(5, $data['changeMinutes']);
        static::assertSame('2026-12-22', $data['until']);
        /** @var list<array{key: string, name: string, liveSince: ?string, directions: array{hin: list<array<string, mixed>>, rueck: list<array<string, mixed>>}}> $hubs */
        $hubs = $data['hubs'];
        static::assertSame('augsburg', $hubs[0]['key']);
        static::assertSame('Augsburg Hbf', $hubs[0]['name']);
        static::assertSame('2026-12-21', $hubs[0]['liveSince'] ?? null);
        $directions = $hubs[0]['directions'];

        // RE 57519 from Schwabmünchen at 22:06, in Augsburg 22:23, RE9 to München at 22:37
        $hin = array_values(array_filter(
            $directions['hin'],
            static fn(array $row): bool => '22:06' === ($row['feeder']['time'] ?? null),
        ));
        static::assertCount(1, $hin);
        static::assertSame('22:23', $hin[0]['arrival']);
        static::assertSame(
            [
                'time' => '22:37',
                'type' => 'ARV',
                'line' => 'RE9',
                'number' => '57087',
                'origin' => 'Ulm Hbf',
                'destination' => 'München Hbf',
            ],
            $hin[0]['connection'],
        );
        static::assertSame(1, $hin[0]['reached']);
        static::assertSame(100, $hin[0]['reachedRate']);
        static::assertSame(1, $hin[0]['avgWait']);

        // RE9 from München at 21:46 (13 minutes late), RE 3292 at 22:32 towards Schwabmünchen
        $rueck = array_values(array_filter(
            $directions['rueck'],
            static fn(array $row): bool => '21:46' === ($row['feeder']['time'] ?? null),
        ));
        static::assertSame('3292', $rueck[0]['connection']['number'] ?? null);
        static::assertSame(1, $rueck[0]['reached']);
    }

    public function testRecentChangesDoNotCountYet(): void
    {
        // 21.12.2026, 23:00 in Schwabmünchen: the change at 22:23 is less than an hour ago
        $data = $this->connections('2026-12-21 22:00');

        /** @var list<array{directions: array{hin: list<mixed>}}> $hubs */
        $hubs = $data['hubs'];
        static::assertSame([], $hubs[0]['directions']['hin']);
    }
}
