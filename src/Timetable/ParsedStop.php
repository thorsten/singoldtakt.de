<?php

declare(strict_types=1);

namespace App\Timetable;

use DateTimeImmutable;

/**
 * One stop of a train at the station as read from a Timetables answer (plan, fchg or rchg).
 * Missing values are null; the plan knows train and planned times, the changes often only new times.
 */
final readonly class ParsedStop
{
    public function __construct(
        public string $id,
        public ?string $eva = null,
        public ?string $trainType = null,
        public ?string $trainNumber = null,
        public ?string $trainOwner = null,
        public ?string $line = null,
        public ?string $origin = null,
        public ?string $destination = null,
        public ?string $platformPlanned = null,
        public ?string $platformChanged = null,
        public ?DateTimeImmutable $arrPlanned = null,
        public ?DateTimeImmutable $arrChanged = null,
        public ?string $arrStatus = null,
        public ?DateTimeImmutable $depPlanned = null,
        public ?DateTimeImmutable $depChanged = null,
        public ?string $depStatus = null,
    ) {}
}
