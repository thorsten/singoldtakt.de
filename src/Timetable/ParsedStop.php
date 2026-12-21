<?php

declare(strict_types=1);

namespace App\Timetable;

use DateTimeImmutable;

/**
 * One train at the station as read from an OpenBoards answer. A departure board fills the departure side, an arrival
 * board the arrival side; both share the journey id. Missing values are null, times are in UTC.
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
        public ?string $arrTimeType = null,
        public ?DateTimeImmutable $depPlanned = null,
        public ?DateTimeImmutable $depChanged = null,
        public ?string $depStatus = null,
        public ?string $depTimeType = null,
    ) {}
}
