<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compressed raw answer of a board request (OpenBoards /departures or /arrivals). Safety net in case the parser misses
 * something: everything can be read in again from here. Clean-up rule follows in phase 6.
 */
#[ORM\Entity]
#[ORM\Table(name: 'raw_changes')]
#[ORM\Index(name: 'idx_raw_changes_time', columns: ['fetched_at'])]
class RawChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT, options: ['unsigned' => true])]
    public ?string $id = null;

    /** @var resource|string */
    #[ORM\Column(type: Types::BLOB)]
    public mixed $bodyGz;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public readonly DateTimeImmutable $fetchedAt,
        #[ORM\Column(type: Types::STRING, length: 12)]
        public readonly string $eva,
        #[ORM\Column(type: Types::STRING, length: 60)]
        public readonly string $endpoint,
        string $bodyGz,
    ) {
        $this->bodyGz = $bodyGz;
    }

    public function body(): string
    {
        $raw = $this->bodyGz;
        if (is_resource($raw)) {
            // MariaDB hands blobs out as streams
            $raw = stream_get_contents($raw);
        }
        $body = is_string($raw) ? gzuncompress($raw) : false;

        return false === $body ? '' : $body;
    }
}
