<?php

declare(strict_types=1);

namespace App\Timetable;

use App\Entity\FetchLog;
use App\Entity\RawChange;
use App\Entity\Stop;
use App\Repository\StopRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * One run of the collector: the planned timetable for the hours around now, then all known changes. Both go into
 * `stops`; every request is logged in `fetch_log`. Running it twice does no harm.
 *
 * Called by the console command app:timetable:collect and by the cron endpoint /api/internal/cron/timetable.
 */
final readonly class TimetableCollector
{
    public function __construct(
        private TimetableClient $client,
        private TimetableParser $parser,
        private StopRepository $stops,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        #[Autowire('%app.timezone%')]
        private string $timezone,
        #[Autowire('%app.collector.plan_hours_back%')]
        private int $hoursBack,
        #[Autowire('%app.collector.plan_hours_ahead%')]
        private int $hoursAhead,
        #[Autowire('%app.collector.keep_raw%')]
        private bool $keepRaw,
    ) {}

    /**
     * @return list<array{endpoint: string, status: int, stops: int}>
     */
    public function collect(): array
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone($this->timezone));
        $results = [];

        // 1. Planned timetable, one request per hour. The slices hardly change; fetching them again costs a few
        //    requests and covers gaps when a cron run was missed.
        for ($offset = -$this->hoursBack; $offset <= $this->hoursAhead; $offset++) {
            $slot = $now->modify(sprintf('%+d hour', $offset));
            $results[] = $this->fetch(sprintf('/plan/%s/%s/%s', $this->eva, $slot->format('ymd'), $slot->format('H')));
        }

        // 2. All known changes: new times, platform changes, cancellations
        $results[] = $this->fetch('/fchg/' . $this->eva);

        return $results;
    }

    /**
     * @return array{endpoint: string, status: int, stops: int}
     */
    private function fetch(string $endpoint): array
    {
        $answer = $this->client->get($endpoint);
        $now = $this->clock->now();
        $parsed = 200 === $answer['status'] ? $this->parser->parse($answer['body'], $this->eva) : [];

        $this->store($parsed, $now);
        $this->entityManager->persist(
            new FetchLog($now, $endpoint, $answer['status'], count($parsed), strlen($answer['body'])),
        );
        // Raw answers only of the change request: the plan can be fetched again, the changes cannot
        if ($this->keepRaw && 200 === $answer['status'] && str_starts_with($endpoint, '/fchg/')) {
            $this->entityManager->persist(new RawChange($now, $this->eva, (string) gzcompress($answer['body'], 9)));
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        return ['endpoint' => $endpoint, 'status' => $answer['status'], 'stops' => count($parsed)];
    }

    /**
     * @param list<ParsedStop> $parsed
     */
    private function store(array $parsed, DateTimeImmutable $now): void
    {
        $known = $this->stops->findByIds(array_map(static fn(ParsedStop $stop): string => $stop->id, $parsed));

        foreach ($parsed as $item) {
            $stop = $known[$item->id] ?? null;
            if (null === $stop) {
                $stop = new Stop($item->id, $item->eva ?? $this->eva, $now);
                $this->entityManager->persist($stop);
                $known[$item->id] = $stop;
            }
            $stop->merge($item, $now);
        }
    }
}
