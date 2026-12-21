<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StopRepository;
use App\Timetable\ParsedStop;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One train at the station on one day. The id is the stop id of the Timetables API, equal in plan and changes.
 * Planned and changed values live in separate columns; all times in UTC.
 */
#[ORM\Entity(repositoryClass: StopRepository::class)]
#[ORM\Table(name: 'stops')]
#[ORM\Index(name: 'idx_stops_dep', columns: ['eva', 'dep_planned'])]
#[ORM\Index(name: 'idx_stops_arr', columns: ['eva', 'arr_planned'])]
#[ORM\Index(name: 'idx_stops_train', columns: ['train_type', 'train_number'])]
class Stop
{
    #[ORM\Column(type: Types::STRING, length: 12)]
    public string $eva;

    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $trainType = null;

    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $trainNumber = null;

    /** Operator code from the feed */
    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $trainOwner = null;

    #[ORM\Column(type: Types::STRING, length: 12, nullable: true)]
    public ?string $line = null;

    /** First station of the planned path */
    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    public ?string $origin = null;

    /** Last station of the planned path */
    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    public ?string $destination = null;

    #[ORM\Column(type: Types::STRING, length: 8, nullable: true)]
    public ?string $platformPlanned = null;

    #[ORM\Column(type: Types::STRING, length: 8, nullable: true)]
    public ?string $platformChanged = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $arrPlanned = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $arrChanged = null;

    /** c = canceled, a = added, p = planned again */
    #[ORM\Column(type: Types::STRING, length: 1, nullable: true, options: ['fixed' => true])]
    public ?string $arrStatus = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $depPlanned = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $depChanged = null;

    #[ORM\Column(type: Types::STRING, length: 1, nullable: true, options: ['fixed' => true])]
    public ?string $depStatus = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $firstSeen;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 64)]
        public readonly string $id,
        string $eva,
        DateTimeImmutable $now,
    ) {
        $this->eva = $eva;
        $this->firstSeen = $now;
        $this->updatedAt = $now;
    }

    /**
     * Takes over every value the stop carries. An empty value never replaces a known one: the plan knows the train
     * and the planned times, the change answer often only the new times.
     */
    public function merge(ParsedStop $stop, DateTimeImmutable $now): void
    {
        $this->mergeTrain($stop);
        $this->mergeArrival($stop);
        $this->mergeDeparture($stop);
        $this->updatedAt = $now;
    }

    private function mergeTrain(ParsedStop $stop): void
    {
        $this->eva = $stop->eva ?? $this->eva;
        $this->trainType = $stop->trainType ?? $this->trainType;
        $this->trainNumber = $stop->trainNumber ?? $this->trainNumber;
        $this->trainOwner = $stop->trainOwner ?? $this->trainOwner;
        $this->line = $stop->line ?? $this->line;
        $this->origin = $stop->origin ?? $this->origin;
        $this->destination = $stop->destination ?? $this->destination;
    }

    private function mergeArrival(ParsedStop $stop): void
    {
        $this->platformPlanned = $stop->platformPlanned ?? $this->platformPlanned;
        $this->platformChanged = $stop->platformChanged ?? $this->platformChanged;
        $this->arrPlanned = $stop->arrPlanned ?? $this->arrPlanned;
        $this->arrChanged = $stop->arrChanged ?? $this->arrChanged;
        $this->arrStatus = $stop->arrStatus ?? $this->arrStatus;
    }

    private function mergeDeparture(ParsedStop $stop): void
    {
        $this->depPlanned = $stop->depPlanned ?? $this->depPlanned;
        $this->depChanged = $stop->depChanged ?? $this->depChanged;
        $this->depStatus = $stop->depStatus ?? $this->depStatus;
    }
}
