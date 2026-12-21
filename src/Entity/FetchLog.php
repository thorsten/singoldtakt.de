<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FetchLogRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One request to the Timetables API, so gaps in the collector become visible. Status 0 means no answer
 * (network error or timeout).
 */
#[ORM\Entity(repositoryClass: FetchLogRepository::class)]
#[ORM\Table(name: 'fetch_log')]
#[ORM\Index(name: 'idx_fetch_log_time', columns: ['fetched_at'])]
class FetchLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT, options: ['unsigned' => true])]
    public ?string $id = null;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public readonly DateTimeImmutable $fetchedAt,
        #[ORM\Column(type: Types::STRING, length: 60)]
        public readonly string $endpoint,
        #[ORM\Column(type: Types::SMALLINT)]
        public readonly int $httpStatus,
        #[ORM\Column(type: Types::INTEGER)]
        public readonly int $stops = 0,
        #[ORM\Column(type: Types::INTEGER)]
        public readonly int $bytes = 0,
    ) {}
}
