<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use App\Entity\TrainStat;
use App\Repository\TrainStatRepository;

/**
 * The figures behind each time of day of the start page head (docs/design/README.md, "Kopf nach Tageszeit"):
 *  - morning: worst train and its worst weekday
 *  - midday: station hours, the best one separately
 *  - evening: worst train and the better train just before it in the same direction
 *  - night: the two worst trains
 */
final readonly class HeroFigures
{
    /** The alternative leaves at most this many minutes before the evening train */
    private const int ALTERNATIVE_MINUTES = 60;

    public function __construct(
        private TrainStatRepository $stats,
    ) {}

    /**
     * @param list<array{train: Train, stat: TrainStat}> $rows ranking rows, worst first
     *
     * @return array{train: ?array<string, mixed>, worstWeekday: ?array<string, mixed>}
     */
    public function morning(array $rows): array
    {
        $worst = DayPeriod::trains($rows, 'morning')[0] ?? null;
        if (null === $worst) {
            return ['train' => null, 'worstWeekday' => null];
        }
        $days = $this->stats->ofTrain($worst['train'], 'weekday');
        usort(
            $days,
            static fn(TrainStat $a, TrainStat $b): int => ($b->problems * $a->trips) <=> ($a->problems * $b->trips),
        );
        $day = $days[0] ?? null;

        return [
            'train' => Ranking::view($worst),
            'worstWeekday' => null === $day ? null : ['weekday' => (int) $day->bucket] + StatsView::stat($day),
        ];
    }

    /**
     * @return array{hours: list<array<string, mixed>>, bestHour: ?array<string, mixed>}
     */
    public function midday(): array
    {
        $hours = array_values(array_filter(
            $this->stats->station('hour'),
            static fn(TrainStat $stat): bool => DayPeriod::contains('midday', (int) $stat->bucket),
        ));
        usort($hours, static fn(TrainStat $a, TrainStat $b): int => (int) $a->bucket <=> (int) $b->bucket);
        $best = $hours;
        usort(
            $best,
            static fn(TrainStat $a, TrainStat $b): int => (
                [$a->problems * $b->trips, (int) $a->bucket] <=> [$b->problems * $a->trips, (int) $b->bucket]
            ),
        );
        $view = static fn(TrainStat $stat): array => ['hour' => (int) $stat->bucket] + StatsView::stat($stat);
        $first = $best[0] ?? null;

        return ['hours' => array_map($view, $hours), 'bestHour' => null === $first ? null : $view($first)];
    }

    /**
     * @param list<array{train: Train, stat: TrainStat}> $rows ranking rows, worst first
     *
     * @return array{train: ?array<string, mixed>, alternative: ?array<string, mixed>}
     */
    public function evening(array $rows): array
    {
        $worst = DayPeriod::trains($rows, 'evening')[0] ?? null;
        if (null === $worst) {
            return ['train' => null, 'alternative' => null];
        }
        $time = $worst['train']->localTime;
        $direction = Direction::of($worst['train']->destination);
        $before = array_values(array_filter(
            $rows,
            static fn(array $row): bool => (
                Direction::of($row['train']->destination) === $direction
                && $row['train']->localTime < $time
                && TrainMatcher::distance($row['train']->localTime, $time) <= self::ALTERNATIVE_MINUTES
                && ($row['stat']->problems * $worst['stat']->trips) < ($worst['stat']->problems * $row['stat']->trips)
            ),
        ));
        usort($before, static fn(array $a, array $b): int => $b['train']->localTime <=> $a['train']->localTime);
        $alternative = $before[0] ?? null;

        return [
            'train' => Ranking::view($worst),
            'alternative' => null === $alternative ? null : Ranking::view($alternative),
        ];
    }

    /**
     * @param list<array{train: Train, stat: TrainStat}> $rows ranking rows, worst first
     *
     * @return array{trains: list<array<string, mixed>>}
     */
    public function night(array $rows): array
    {
        return ['trains' => array_map(Ranking::view(...), array_slice(DayPeriod::trains($rows, 'night'), 0, 2))];
    }
}
