<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use App\Entity\TrainStat;

/**
 * Times of day of the start page head (docs/design/README.md): morning 5–10 h, midday 10–16 h, evening 16–22 h,
 * night 22–5 h.
 */
final class DayPeriod
{
    public const array HOURS = ['morning' => [5, 10], 'midday' => [10, 16], 'evening' => [16, 22], 'night' => [22, 5]];

    public static function of(int $hour): string
    {
        foreach (self::HOURS as $name => [$from, $until]) {
            if (self::contains($name, $hour)) {
                return $name;
            }
        }

        return 'night';
    }

    public static function contains(string $period, int $hour): bool
    {
        [$from, $until] = self::HOURS[$period] ?? [0, 0];

        return $from < $until ? $hour >= $from && $hour < $until : $hour >= $from || $hour < $until;
    }

    /**
     * @param list<array{train: Train, stat: TrainStat}> $rows
     *
     * @return list<array{train: Train, stat: TrainStat}>
     */
    public static function trains(array $rows, string $period): array
    {
        return array_values(array_filter($rows, static fn(array $row): bool => self::contains(
            $period,
            (int) substr($row['train']->localTime, 0, 2),
        )));
    }

    /**
     * @return array{from: int, until: int}
     */
    public static function range(string $period): array
    {
        [$from, $until] = self::HOURS[$period] ?? [0, 0];

        return ['from' => $from, 'until' => $until];
    }
}
