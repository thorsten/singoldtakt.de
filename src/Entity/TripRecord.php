<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TripRecordRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One journey after joining coupled parts (docs/PLAN.md 5.2), assigned to a train (5.3). Rebuilt per local day from
 * stops and archive_stops. The local columns save the time zone arithmetic in every query.
 */
#[ORM\Entity(repositoryClass: TripRecordRepository::class)]
#[ORM\Table(name: 'trips')]
#[ORM\Index(name: 'idx_trips_date', columns: ['local_date'])]
#[ORM\Index(name: 'idx_trips_train', columns: ['train_id', 'planned'])]
class TripRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    public ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Train::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public Train $train,
        /** Planned departure, for trains ending here the planned arrival (UTC) */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public DateTimeImmutable $planned,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public DateTimeImmutable $localDate,
        /** Y-m */
        #[ORM\Column(type: Types::STRING, length: 7, options: ['fixed' => true])]
        public string $localMonth,
        /** H:i */
        #[ORM\Column(type: Types::STRING, length: 5, options: ['fixed' => true])]
        public string $localTime,
        /** 1 = Monday … 7 = Sunday */
        #[ORM\Column(type: Types::SMALLINT)]
        public int $weekday,
        #[ORM\Column(type: Types::SMALLINT)]
        public int $hour,
        #[ORM\Column(type: Types::STRING, length: 12)]
        public string $trainType,
        #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
        public ?string $destination,
        /** augsburg or sued, see Direction */
        #[ORM\Column(type: Types::STRING, length: 8)]
        public string $direction,
        /** Train numbers of all parts, comma separated */
        #[ORM\Column(type: Types::STRING, length: 120)]
        public string $numbers,
        #[ORM\Column(type: Types::SMALLINT)]
        public int $delayMin,
        #[ORM\Column(type: Types::BOOLEAN)]
        public bool $canceled,
        #[ORM\Column(type: Types::BOOLEAN)]
        public bool $problem,
        #[ORM\Column(type: Types::SMALLINT)]
        public int $parts,
        /** live or archive (live as soon as one part comes from the collector) */
        #[ORM\Column(type: Types::STRING, length: 8)]
        public string $source,
    ) {}
}
