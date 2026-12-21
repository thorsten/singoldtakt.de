<?php

declare(strict_types=1);

namespace App\History;

use App\Entity\ArchiveStop;
use App\Entity\Stop;
use DateTimeImmutable;

/**
 * One train part at the station, from the live collector or from the archive, reduced to what the counting needs.
 * planned is the planned departure, for trains ending here the planned arrival (UTC). delayMin follows the archive:
 * last known time minus planned time in whole minutes, 0 without a known change.
 */
final readonly class HistoricStop
{
    public const string LIVE = 'live';
    public const string ARCHIVE = 'archive';

    public function __construct(
        public string $source,
        public DateTimeImmutable $planned,
        public ?string $trainType,
        public ?string $trainNumber,
        public ?string $destination,
        public bool $canceled,
        public int $delayMin,
    ) {}

    public static function fromLive(Stop $stop): ?self
    {
        $planned = $stop->depPlanned ?? $stop->arrPlanned;
        if (null === $planned) {
            return null;
        }
        $actual = $stop->depChanged ?? $stop->arrChanged ?? $planned;

        return new self(
            self::LIVE,
            $planned,
            $stop->trainType,
            $stop->trainNumber,
            $stop->destination,
            'c' === $stop->arrStatus || 'c' === $stop->depStatus,
            self::minutes($planned, $actual),
        );
    }

    public static function fromArchive(ArchiveStop $stop): ?self
    {
        $planned = $stop->depPlanned ?? $stop->arrPlanned;
        if (null === $planned) {
            return null;
        }
        $actual = $stop->depChanged ?? $stop->arrChanged ?? $planned;

        return new self(
            self::ARCHIVE,
            $planned,
            $stop->trainType,
            $stop->trainNumber,
            $stop->destination,
            $stop->arrCanceled || $stop->depCanceled,
            $stop->delayMin ?? self::minutes($planned, $actual),
        );
    }

    /**
     * Key under which a live stop and an archive stop are the same train part.
     */
    public function key(): string
    {
        return ($this->trainNumber ?? '') . '@' . $this->planned->format('Y-m-d H:i');
    }

    /**
     * Whole minutes from planned to actual. Seconds of the live data are cut off like in the archive, which only
     * knows minutes: 5:59 late counts as 5 minutes.
     */
    private static function minutes(DateTimeImmutable $planned, DateTimeImmutable $actual): int
    {
        return intdiv($actual->getTimestamp(), 60) - intdiv($planned->getTimestamp(), 60);
    }
}
