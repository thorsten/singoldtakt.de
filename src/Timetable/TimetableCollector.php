<?php

declare(strict_types=1);

namespace App\Timetable;

use App\Entity\FetchLog;
use App\Entity\RawChange;
use App\Entity\Stop;
use App\Repository\StopRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * One run of the collector: departure and arrival board of the station for a window around now. Every answer is the
 * current state of each train (schedule, forecast or real time), so a run simply updates `stops`. Every request is
 * logged in `fetch_log`. Running it twice does no harm.
 *
 * The change station for the connection to München (Augsburg Hbf, docs/PLAN.md phase 7) is collected in the same
 * run: regional trains only, in shorter windows, because a busy station reaches the limit of 50 entries.
 *
 * Called by the console command app:timetable:collect and by the cron endpoint /api/internal/cron/timetable.
 */
final readonly class TimetableCollector
{
    /** OpenBoards allows at most 50 entries per transport type and a window of at most 8 hours */
    private const int MAX_ENTRIES = 50;

    public function __construct(
        private OpenBoardsClient $client,
        private BoardParser $parser,
        private StopRepository $stops,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        #[Autowire('%app.collector.hours_back%')]
        private int $hoursBack,
        #[Autowire('%app.collector.hours_ahead%')]
        private int $hoursAhead,
        #[Autowire('%app.collector.keep_raw%')]
        private bool $keepRaw,
        #[Autowire('%app.hub.eva%')]
        private string $hubEva,
        /** @var list<string> */
        #[Autowire('%app.hub.transport_types%')]
        private array $hubTypes,
        /** @var list<array{0: int, 1: int}> minutes from now */
        #[Autowire('%app.hub.windows%')]
        private array $hubWindows,
    ) {}

    private function home(): BoardTarget
    {
        return new BoardTarget($this->eva, keepRaw: $this->keepRaw);
    }

    /**
     * Regional trains of the change station in its windows around now; nothing if no change station is configured.
     *
     * @return list<array{endpoint: string, status: int, stops: int, truncated: list<string>}>
     */
    public function collectHub(): array
    {
        if ('' === $this->hubEva) {
            return [];
        }
        $now = $this->clock->now();
        $target = BoardTarget::hub($this->hubEva, $this->hubTypes);
        $results = [];
        foreach ($this->hubWindows as [$from, $until]) {
            array_push($results, ...$this->collectWindow(
                $now->modify(sprintf('%+d minutes', $from)),
                $now->modify(sprintf('%+d minutes', $until)),
                $target,
            ));
        }

        return $results;
    }

    /**
     * Window around now: trains of the last hours come with their real times, the next hours with schedule or forecast.
     *
     * @return list<array{endpoint: string, status: int, stops: int, truncated: list<string>}>
     */
    public function collect(): array
    {
        $now = $this->clock->now();

        return $this->collectWindow(
            $now->modify(sprintf('-%d hours', $this->hoursBack)),
            $now->modify(sprintf('+%d hours', $this->hoursAhead)),
        );
    }

    /**
     * Any window of at most 8 hours, also in the past (OpenBoards keeps 30 days), e.g. to close gaps.
     *
     * @return list<array{endpoint: string, status: int, stops: int, truncated: list<string>}>
     */
    public function collectWindow(DateTimeImmutable $start, DateTimeImmutable $end, ?BoardTarget $target = null): array
    {
        $target ??= $this->home();
        $body = [
            'stopPlaceOrStation' => ['evaNumbers' => [$target->eva], 'boardConfigurations' => ['NONE']],
            'timeWindow' => [
                'timeStart' => $start->format(DateTimeInterface::ATOM),
                'timeEnd' => $end->format(DateTimeInterface::ATOM),
            ],
            'maxEntriesPerTransportType' => self::MAX_ENTRIES,
            'maxViaStops' => 0,
            'languages' => ['deu'],
            'sortBy' => 'TIME_SCHEDULE',
        ];
        if ([] !== $target->transportTypes) {
            $body['transportTypes'] = $target->transportTypes;
        }

        return [
            $this->fetch('/departures', $body, $this->parser->parseDepartures(...), $target),
            $this->fetch('/arrivals', $body, $this->parser->parseArrivals(...), $target),
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @param callable(string): Board $parse
     *
     * @return array{endpoint: string, status: int, stops: int, truncated: list<string>}
     */
    private function fetch(string $endpoint, array $body, callable $parse, BoardTarget $target): array
    {
        $answer = $this->client->post($endpoint, $body);
        $now = $this->clock->now();
        $board = 200 === $answer['status'] ? $parse($answer['body']) : new Board();
        if ([] !== $board->truncatedTransportTypes) {
            $this->logger->warning(sprintf(
                'OpenBoards %s truncated at %d entries for %s',
                $endpoint . $target->logSuffix,
                self::MAX_ENTRIES,
                implode(', ', $board->truncatedTransportTypes),
            ));
        }

        $this->store($board->stops, $now, $target);
        $this->entityManager->persist(
            new FetchLog(
                $now,
                $endpoint . $target->logSuffix,
                $answer['status'],
                count($board->stops),
                strlen($answer['body']),
            ),
        );
        if ($target->keepRaw && 200 === $answer['status']) {
            $this->entityManager->persist(
                new RawChange($now, $target->eva, $endpoint, (string) gzcompress($answer['body'], 9)),
            );
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        return [
            'endpoint' => $endpoint . $target->logSuffix,
            'status' => $answer['status'],
            'stops' => count($board->stops),
            'truncated' => $board->truncatedTransportTypes,
        ];
    }

    /**
     * @param list<ParsedStop> $parsed
     */
    private function store(array $parsed, DateTimeImmutable $now, BoardTarget $target): void
    {
        $known = $this->stops->findByIds(array_map(
            static fn(ParsedStop $stop): string => $target->idPrefix . $stop->id,
            $parsed,
        ));

        foreach ($parsed as $item) {
            $id = $target->idPrefix . $item->id;
            $stop = $known[$id] ?? null;
            if (null === $stop) {
                $stop = new Stop($id, $item->eva ?? $target->eva, $now);
                $this->entityManager->persist($stop);
                $known[$id] = $stop;
            }
            $stop->merge($item, $now);
        }
    }
}
