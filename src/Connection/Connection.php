<?php

declare(strict_types=1);

namespace App\Connection;

use App\Entity\Stop;
use DateTimeImmutable;

/**
 * One change in Augsburg Hbf: a feeder arrives, the planned connection leaves at least five minutes later.
 * Outcome: reached, missed (a later train was taken), feeder_canceled, or no_connection (nothing to catch).
 */
final readonly class Connection
{
    public const string TO_MUNICH = 'hin';
    public const string FROM_MUNICH = 'rueck';

    public const string REACHED = 'reached';
    public const string MISSED = 'missed';
    public const string FEEDER_CANCELED = 'feeder_canceled';
    public const string NO_CONNECTION = 'no_connection';

    public function __construct(
        public string $direction,
        /** The feeder at the station where the trip starts: Schwabmünchen (hin) or Augsburg Hbf (rueck) */
        public Stop $feeder,
        public DateTimeImmutable $arrivalPlanned,
        public ?Stop $planned,
        public ?Stop $taken,
        public string $outcome,
        /** Minutes the passenger leaves later than planned: taken departure minus planned departure */
        public ?int $waitMin,
    ) {}
}
