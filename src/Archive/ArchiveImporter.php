<?php

declare(strict_types=1);

namespace App\Archive;

use App\Connection\Hubs;
use App\Entity\ArchiveStop;
use App\Repository\ArchiveStopRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes one export of scripts/archive_export.py into archive_stops. Rows are matched by id, so importing a month
 * twice updates it instead of doubling it. Rows of the station and of the change stations (Augsburg Hbf, Buchloe) are taken; rows of other
 * stations and rows without id or planned time are skipped. Only rows of the station count for the rebuilt days.
 */
final readonly class ArchiveImporter
{
    private const int CHUNK = 500;

    public function __construct(
        private ArchiveStopRepository $stops,
        private ArchiveRowMapper $mapper,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        private Hubs $hubs,
    ) {}

    /**
     * @param array<array-key, mixed> $payload {month?: string, rows: list<array>}
     */
    public function import(array $payload): ImportResult
    {
        $rows = $payload['rows'] ?? null;
        if (!is_array($rows)) {
            return ImportResult::failed('Payload needs a list "rows".');
        }

        $valid = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = ArchiveRowMapper::id($row);
            $eva = ArchiveRowMapper::eva($row);
            if (
                null !== $id
                && in_array($eva, [$this->eva, ...$this->hubs->evas()], true)
                && $this->mapper->hasPlannedTime($row)
            ) {
                $valid[$id] = $row;
            }
        }

        $result = new ImportResult(
            month: is_string($payload['month'] ?? null) ? $payload['month'] : null,
            skipped: count($rows) - count($valid),
        );
        if ([] === $valid) {
            return $result->withMessage('No usable rows for this station.');
        }

        $now = $this->clock->now();
        foreach (array_chunk($valid, self::CHUNK, true) as $chunk) {
            $known = $this->stops->findByIds(array_map(strval(...), array_keys($chunk)));
            foreach ($chunk as $id => $row) {
                $stop = $known[$id] ?? null;
                $result->inserted += null === $stop ? 1 : 0;
                $result->updated += null === $stop ? 0 : 1;
                if (null === $stop) {
                    $stop = new ArchiveStop($id, $now);
                    $this->entityManager->persist($stop);
                }
                $this->mapper->apply($stop, $row, $now);
                if ($this->eva === $stop->eva) {
                    $result->cover($stop->depPlanned ?? $stop->arrPlanned);
                }
            }
            $this->entityManager->flush();
            $this->entityManager->clear();
        }

        return $result;
    }
}
