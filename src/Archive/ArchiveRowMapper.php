<?php

declare(strict_types=1);

namespace App\Archive;

use App\Entity\ArchiveStop;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Takes one row of scripts/archive_export.py over into an ArchiveStop. The archive gives local times without offset
 * (Europe/Berlin); they are stored in UTC like everything else.
 */
final readonly class ArchiveRowMapper
{
    public function __construct(
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {}

    /**
     * Id of a valid row, null if the row has no usable id or no planned time.
     *
     * @param array<array-key, mixed> $row
     */
    public static function id(array $row): ?string
    {
        $id = $row['id'] ?? null;

        return is_string($id) && '' !== $id && strlen($id) <= 64 ? $id : null;
    }

    /**
     * The archive writes the station number with a leading zero, OpenBoards without.
     *
     * @param array<array-key, mixed> $row
     */
    public static function eva(array $row): string
    {
        return ltrim(self::text($row, 'eva') ?? '', '0');
    }

    /**
     * @param array<array-key, mixed> $row
     */
    public function apply(ArchiveStop $stop, array $row, DateTimeImmutable $now): void
    {
        $stop->eva = self::eva($row);
        $stop->trainType = self::text($row, 'train_type', 12);
        $stop->trainNumber = self::text($row, 'train_number', 12);
        $stop->line = self::text($row, 'line_number', 12);
        $stop->origin = self::text($row, 'origin', 80);
        $stop->destination = self::text($row, 'final_destination_station', 80);
        $stop->arrPlanned = $this->time($row, 'arrival_planned_time');
        $stop->arrChanged = $this->time($row, 'arrival_change_time');
        $stop->arrCanceled = true === ($row['arrival_is_canceled'] ?? null);
        $stop->depPlanned = $this->time($row, 'departure_planned_time');
        $stop->depChanged = $this->time($row, 'departure_change_time');
        $stop->depCanceled = true === ($row['departure_is_canceled'] ?? null);
        $delay = $row['delay_in_min'] ?? null;
        $stop->delayMin = is_int($delay) ? $delay : null;
        $stop->additional = true === ($row['is_additional_stop'] ?? null);
        $stop->replacement = true === ($row['is_replacement_train'] ?? null);
        $stop->importedAt = $now;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    public function hasPlannedTime(array $row): bool
    {
        return (
            null !== $this->time($row, 'departure_planned_time')
            || null !== $this->time($row, 'arrival_planned_time')
        );
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function text(array $row, string $key, int $max = 255): ?string
    {
        $value = $row[$key] ?? null;
        if (is_int($value)) {
            $value = (string) $value;
        }

        return is_string($value) && '' !== $value ? mb_substr($value, 0, $max) : null;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function time(array $row, string $key): ?DateTimeImmutable
    {
        $value = $row[$key] ?? null;
        if (!is_string($value) || '' === $value) {
            return null;
        }
        try {
            $local = new DateTimeImmutable($value, new DateTimeZone($this->timezone));
        } catch (Exception) {
            return null;
        }

        return $local->setTimezone(new DateTimeZone('UTC'));
    }
}
