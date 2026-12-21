<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stats;

use App\Entity\Train;
use App\Entity\TrainStat;
use App\Stats\DayPeriod;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Head of the start page by time of day. The trains and counts are made up for the test (shaped like the
 * pre-analysis, see docs/design/README.md) and written straight into trains and train_stats.
 */
final class HeroTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: int, 4: int}> $trains time, type, destination, trips, problems
     * @param array<string, list<array{0: string, 1: int, 2: int}>> $buckets dimension => bucket, trips, problems
     *
     * @return list<Train>
     */
    private function seed(array $trains, array $buckets = [], string $lastSeen = '2026-12-20 12:00'): array
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $seen = new DateTimeImmutable($lastSeen, new DateTimeZone('UTC'));
        $created = [];
        foreach ($trains as [$time, $type, $destination, $trips, $problems]) {
            $train = new Train($type, $time, $destination, $seen);
            $entityManager->persist($train);
            $entityManager->persist(new TrainStat($train, 'all', 'all', $trips, $problems, 0, $trips * 3, $trips));
            $created[] = $train;
        }
        foreach ($buckets as $dimension => $rows) {
            foreach ($rows as [$bucket, $trips, $problems]) {
                $train = 'weekday' === $dimension ? $created[0] : null;
                $entityManager->persist(new TrainStat($train, $dimension, $bucket, $trips, $problems, 0));
            }
        }
        $entityManager->flush();

        return $created;
    }

    /**
     * @return array<string, mixed>
     */
    private function hero(string $now): array
    {
        self::mockTime(new DateTimeImmutable($now, new DateTimeZone('UTC')));
        $this->client->request('GET', '/api/hero');
        static::assertResponseIsSuccessful();

        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testHeroPicksTheFiguresOfEachTimeOfDay(): void
    {
        $this->seed([
            ['07:00', 'RE',  'Augsburg Hbf', 100, 61],
            ['07:37', 'BRB', 'Augsburg Hbf', 100, 40],
            ['19:48', 'BRB', 'Augsburg Hbf', 100, 5],
            ['20:04', 'RE',  'Augsburg Hbf', 100, 60],
            ['20:48', 'BRB', 'Augsburg Hbf', 100, 10],
            ['20:53', 'RE',  'Memmingen',    100, 2],
            ['21:04', 'RE',  'Augsburg Hbf', 100, 50],
            ['23:04', 'RE',  'Augsburg Hbf', 100, 54],
            ['23:53', 'RE',  'Memmingen',    100, 47],
            ['00:14', 'RE',  'Buchloe',      100, 20],
            ['12:00', 'BRB', 'Füssen',       10,  9],
        ], [
            'weekday' => [['1', 50, 30], ['3', 50, 40], ['6', 50, 20]],
            'hour' => [['9', 100, 20], ['12', 100, 1], ['13', 100, 1], ['14', 100, 6], ['16', 100, 15]],
        ]);

        // 21.12.2026, 07:15 in Schwabmünchen
        $data = $this->hero('2026-12-21 06:15');
        static::assertSame('morning', $data['current']);
        static::assertSame(['from' => null, 'until' => null], $data['period']);
        /** @var array{morning: array<string, mixed>, midday: array<string, mixed>, evening: array<string, mixed>, night: array<string, mixed>} $periods */
        $periods = $data['periods'];

        static::assertSame(5, $periods['morning']['from']);
        static::assertSame('07:00', $periods['morning']['train']['train']['time'] ?? null);
        static::assertSame(61, $periods['morning']['train']['problemRate'] ?? null);
        static::assertSame(3, $periods['morning']['train']['avgDelay'] ?? null);
        static::assertSame(3, $periods['morning']['worstWeekday']['weekday'] ?? null);
        static::assertSame(80, $periods['morning']['worstWeekday']['problemRate'] ?? null);

        // 12 and 13 tie at 1 %, the earlier hour wins; 9 and 16 lie outside
        static::assertSame([12, 13, 14], array_column($periods['midday']['hours'], 'hour'));
        static::assertSame(12, $periods['midday']['bestHour']['hour'] ?? null);

        // 20:04 (60 %) is worse than 21:04 (50 %), so it is the worst evening train
        static::assertSame('20:04', $periods['evening']['train']['train']['time'] ?? null);
        // The better train just before it in the same direction: 19:48 BRB (20:53 is later, Memmingen is south)
        static::assertSame('19:48', $periods['evening']['alternative']['train']['time'] ?? null);

        /** @var list<array{train: array{time: string}}> $night */
        $night = $periods['night']['trains'];
        static::assertSame(
            ['23:04', '23:53'],
            array_map(static fn(array $row): string => $row['train']['time'], $night),
        );
    }

    public function testEveningAlternativeIsTheLatestBetterTrainWithinAnHour(): void
    {
        $this->seed([
            ['19:48', 'BRB', 'Augsburg Hbf', 100, 5],
            ['20:48', 'BRB', 'Augsburg Hbf', 100, 10],
            ['21:04', 'RE',  'Augsburg Hbf', 100, 50],
        ]);

        $data = $this->hero('2026-12-21 19:00');
        /** @var array{evening: array{train: array{train: array{time: string}}, alternative: array{train: array{time: string}}}} $periods */
        $periods = $data['periods'];

        static::assertSame('evening', $data['current']);
        static::assertSame('21:04', $periods['evening']['train']['train']['time']);
        static::assertSame('20:48', $periods['evening']['alternative']['train']['time']);
    }

    public function testEmptyDatabaseGivesEmptyPeriods(): void
    {
        $data = $this->hero('2026-12-21 23:30');
        /** @var array<string, array<string, mixed>> $periods */
        $periods = $data['periods'];

        static::assertSame('night', $data['current']);
        static::assertNull($periods['morning']['train']);
        static::assertNull($periods['morning']['worstWeekday']);
        static::assertNull($periods['midday']['bestHour']);
        static::assertNull($periods['evening']['train']);
        static::assertNull($periods['evening']['alternative']);
        static::assertSame([], $periods['night']['trains']);
    }

    public function testTrainsThatNoLongerRunAreLeftOut(): void
    {
        $this->seed([['07:00', 'RE', 'Augsburg Hbf', 100, 61]], [], '2026-09-01 06:00');

        $data = $this->hero('2026-12-21 06:15');
        /** @var array{morning: array{train: mixed}} $periods */
        $periods = $data['periods'];

        static::assertNull($periods['morning']['train']);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function hours(): iterable
    {
        yield '4 h' => [4, 'night'];
        yield '5 h' => [5, 'morning'];
        yield '9 h' => [9, 'morning'];
        yield '10 h' => [10, 'midday'];
        yield '15 h' => [15, 'midday'];
        yield '16 h' => [16, 'evening'];
        yield '21 h' => [21, 'evening'];
        yield '22 h' => [22, 'night'];
        yield '0 h' => [0, 'night'];
    }

    #[DataProvider('hours')]
    public function testPeriodOfHour(int $hour, string $period): void
    {
        static::assertSame($period, DayPeriod::of($hour));
    }
}
