<?php

declare(strict_types=1);

namespace App\History;

use App\Repository\ArchiveStopRepository;
use App\Repository\StopRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * All train parts of the station in a time range, from both sources. Live wins: an archive row only counts if the
 * collector has no stop with the same train number and planned time. So the archive fills the gaps before the
 * collector started and during its outages.
 */
final readonly class StopHistory
{
    public function __construct(
        private StopRepository $live,
        private ArchiveStopRepository $archive,
        #[Autowire('%app.station.eva%')]
        private string $eva,
    ) {}

    /**
     * @return list<HistoricStop> ordered by planned time
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $stops = [];
        $liveKeys = [];
        foreach ($this->live->findPlannedBetween($this->eva, $from, $until) as $stop) {
            $historic = HistoricStop::fromLive($stop);
            if (null !== $historic) {
                $stops[] = $historic;
                $liveKeys[$historic->key()] = true;
            }
        }
        // Archive rows are not compared with each other: the archive does hold parts with the same number and time
        foreach ($this->archive->findPlannedBetween($this->eva, $from, $until) as $stop) {
            $historic = HistoricStop::fromArchive($stop);
            if (null !== $historic && !($liveKeys[$historic->key()] ?? false)) {
                $stops[] = $historic;
            }
        }

        usort($stops, static fn(HistoricStop $a, HistoricStop $b): int => $a->planned <=> $b->planned);

        return $stops;
    }
}
