<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TrainStatRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Condensed counts from trips, so the pages need no heavy queries. train null = the whole station.
 * Dimensions: all (bucket "all"), weekday (1–7), month (Y-m), hour (0–23), type ("augsburg RE", station only).
 */
#[ORM\Entity(repositoryClass: TrainStatRepository::class)]
#[ORM\Table(name: 'train_stats')]
#[ORM\UniqueConstraint(name: 'uniq_train_stats', columns: ['train_id', 'dimension', 'bucket'])]
#[ORM\Index(name: 'idx_train_stats_dimension', columns: ['dimension', 'bucket'])]
class TrainStat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    public ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Train::class)]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        public ?Train $train,
        #[ORM\Column(type: Types::STRING, length: 16)]
        public string $dimension,
        #[ORM\Column(type: Types::STRING, length: 32)]
        public string $bucket,
        #[ORM\Column(type: Types::INTEGER)]
        public int $trips,
        #[ORM\Column(type: Types::INTEGER)]
        public int $problems,
        #[ORM\Column(type: Types::INTEGER)]
        public int $canceled,
        /** Sum of the delays of the trips that ran (not cancelled), for the average delay */
        #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
        public int $delaySum = 0,
        /** Trips that ran (not cancelled) */
        #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
        public int $running = 0,
    ) {}
}
