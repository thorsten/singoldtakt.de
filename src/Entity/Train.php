<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TrainRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One train in the sense of docs/PLAN.md 5.3: the same journey over months, even when its number or its planned time
 * changes slightly. Time and destination are those of the latest trip; numbers collects every number seen.
 */
#[ORM\Entity(repositoryClass: TrainRepository::class)]
#[ORM\Table(name: 'trains')]
class Train
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    public ?int $id = null;

    /** Local planned time of the latest trip, H:i */
    #[ORM\Column(type: Types::STRING, length: 5, options: ['fixed' => true])]
    public string $localTime;

    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    public ?string $destination;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    public array $numbers = [];

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $firstSeen;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $lastSeen;

    public function __construct(
        #[ORM\Column(type: Types::STRING, length: 12)]
        public readonly string $trainType,
        string $localTime,
        ?string $destination,
        DateTimeImmutable $seen,
    ) {
        $this->localTime = $localTime;
        $this->destination = $destination;
        $this->firstSeen = $seen;
        $this->lastSeen = $seen;
    }

    /**
     * @param list<string> $numbers
     */
    public function see(DateTimeImmutable $planned, string $localTime, ?string $destination, array $numbers): void
    {
        $this->numbers = array_values(array_unique([...$this->numbers, ...$numbers]));
        if ($planned < $this->firstSeen) {
            $this->firstSeen = $planned;
        }
        if ($planned >= $this->lastSeen) {
            $this->lastSeen = $planned;
            $this->localTime = $localTime;
            $this->destination = $destination;
        }
    }

    public function hasNumber(string $number): bool
    {
        return in_array($number, $this->numbers, true);
    }
}
