<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use App\Repository\TrainRepository;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Review of one calendar year, counted from trips (train_stats covers the whole period, not a year). A year is known
 * when it has trips in January; it is ready once it is over and its December came in from the archive, so the
 * days before the collector started are complete (docs/DECISIONS.md).
 */
final readonly class YearReview
{
    public function __construct(
        private YearTrips $trips,
        private TrainRepository $trains,
        private ClockInterface $clock,
        #[Autowire('%app.timezone%')]
        private string $timezone,
        #[Autowire('%app.stats.min_trips%')]
        private int $minTrips,
    ) {}

    /**
     * A year is known when it has trips in January, so a review never starts in the middle of a year.
     */
    public function known(int $year): bool
    {
        return $this->trips->hasMonth($year . '-01');
    }

    /**
     * Years whose review is ready, oldest first.
     *
     * @return list<int>
     */
    public function released(): array
    {
        return array_values(array_filter($this->trips->yearsWithJanuary(), $this->ready(...)));
    }

    /**
     * @return array<string, mixed>|null null for a year without trips in January
     */
    public function of(int $year): ?array
    {
        if (!$this->known($year)) {
            return null;
        }
        if (!$this->ready($year)) {
            return ['year' => $year, 'status' => 'pending'];
        }
        $days = $this->trips->days($year);
        $dates = array_keys($days);

        return [
            'year' => $year,
            'status' => 'ready',
            'period' => ['from' => $dates[0] ?? null, 'until' => $dates[array_key_last($dates) ?? 0] ?? null],
            'total' => $this->trips->total($year),
            'months' => array_map(
                static fn(array $month): array => ['month' => $month['keys'][0]] + $month['counts'],
                $this->trips->months($year),
            ),
            'worstDay' => self::worstDay($days),
            'gaps' => self::gaps($year, $days),
            'minTrips' => $this->minTrips,
            'trains' => $this->bestAndWorst($year),
            'compare' => $this->trips->compare($year),
        ];
    }

    private function ready(int $year): bool
    {
        $end = new DateTimeImmutable(($year + 1) . '-01-01', new DateTimeZone($this->timezone));

        return $this->clock->now() >= $end && $this->trips->hasMonth($year . '-12', 'archive');
    }

    /**
     * The day with the most problems; more cancellations, then the earlier day break a tie.
     *
     * @param array<string, array<string, mixed>> $days
     *
     * @return array<string, mixed>|null
     */
    private static function worstDay(array $days): ?array
    {
        $worst = null;
        foreach ($days as $date => $counts) {
            $better =
                null !== $worst
                && [$counts['problems'], $counts['canceled']] <= [$worst['problems'], $worst['canceled']];
            if ($better) {
                continue;
            }
            $worst = ['date' => $date] + $counts;
        }

        return $worst;
    }

    /**
     * Days of the year without a single trip.
     *
     * @param array<string, array<string, mixed>> $days
     *
     * @return list<string>
     */
    private static function gaps(int $year, array $days): array
    {
        $gaps = [];
        $period = new DatePeriod(
            new DateTimeImmutable($year . '-01-01'),
            new DateInterval('P1D'),
            new DateTimeImmutable(($year + 1) . '-01-01'),
        );
        foreach ($period as $day) {
            $date = $day->format('Y-m-d');
            if (!array_key_exists($date, $days)) {
                $gaps[] = $date;
            }
        }

        return $gaps;
    }

    /**
     * Most and least reliable train of the year, among trains with enough trips in it. Rates are compared by
     * cross-multiplying; more trips, then the earlier departure break a tie.
     *
     * @return array{best: ?array<string, mixed>, worst: ?array<string, mixed>}
     */
    private function bestAndWorst(int $year): array
    {
        $rows = [];
        foreach ($this->trips->trains($year, $this->minTrips) as $id => $counts) {
            $train = $this->trains->find($id);
            if (!$train instanceof Train) {
                continue;
            }
            $rows[] = ['train' => $train, 'counts' => $counts];
        }
        /**
         * @param array{counts: array{trips: int, problems: int, ...}, ...} $row
         * @param array{counts: array{trips: int, problems: int, ...}, ...} $other
         */
        $rate = static fn(array $row, array $other): int => $row['counts']['problems'] * $other['counts']['trips'];
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                [$rate($a, $b), $b['counts']['trips'], $a['train']->localTime] <=> [
                    $rate($b, $a),
                    $a['counts']['trips'],
                    $b['train']->localTime,
                ]
            ),
        );
        $best = $rows[0] ?? null;
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                [$rate($b, $a), $b['counts']['trips'], $a['train']->localTime] <=> [
                    $rate($a, $b),
                    $a['counts']['trips'],
                    $b['train']->localTime,
                ]
            ),
        );
        $worst = $rows[0] ?? null;

        return ['best' => self::view($best), 'worst' => self::view($worst)];
    }

    /**
     * @param array{train: Train, counts: array<string, mixed>}|null $row
     *
     * @return array<string, mixed>|null
     */
    private static function view(?array $row): ?array
    {
        return null === $row ? null : ['train' => StatsView::train($row['train'])] + $row['counts'];
    }
}
