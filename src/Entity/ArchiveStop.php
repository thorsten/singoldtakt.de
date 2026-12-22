<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ArchiveStopRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One row of the archive piebro/deutsche-bahn-data: one train part at the station (or at the hub Augsburg Hbf) on one
 * day. The id is the stop id of DB Timetables, which the live collector (OpenBoards) does not share. It reads
 * "<train_line_ride_id>-<start of the ride>-<station number>"; without the station number it is the same at every
 * station of the ride. All times in UTC.
 */
#[ORM\Entity(repositoryClass: ArchiveStopRepository::class)]
#[ORM\Table(name: 'archive_stops')]
#[ORM\Index(name: 'idx_archive_stops_dep', columns: ['eva', 'dep_planned'])]
#[ORM\Index(name: 'idx_archive_stops_arr', columns: ['eva', 'arr_planned'])]
class ArchiveStop
{
    #[ORM\Column(type: Types::STRING, length: 12)]
    public string $eva = '';

    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $trainType = null;

    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $trainNumber = null;

    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $line = null;

    /** Only for rows at the hub: "München Hbf" if the ride came from there, see scripts/archive_export.py */
    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    public ?string $origin = null;

    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    public ?string $destination = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $arrPlanned = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $arrChanged = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $arrCanceled = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $depPlanned = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $depChanged = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $depCanceled = false;

    /** delay_in_min of the archive: last known time minus planned time, in whole minutes */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    public ?int $delayMin = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $additional = false;

    #[ORM\Column(type: Types::BOOLEAN)]
    public bool $replacement = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $importedAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 64)]
        public readonly string $id,
        DateTimeImmutable $now,
    ) {
        $this->importedAt = $now;
    }

    /**
     * The ride this row belongs to: the id without the station number.
     */
    public function ride(): string
    {
        return preg_replace('/-[0-9]+$/', '', $this->id) ?? $this->id;
    }
}
