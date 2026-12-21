<?php

declare(strict_types=1);

namespace App\History;

use DateTimeImmutable;

/**
 * One journey after joining the parts of a coupled train (docs/PLAN.md 5.2): same planned time, train type and
 * destination. The delay is the largest of the parts; cancelled only if every part is cancelled.
 */
final class Trip
{
    public int $parts = 1;

    /** @var list<string> train numbers of all parts */
    public array $numbers = [];

    public function __construct(
        public readonly DateTimeImmutable $planned,
        public readonly ?string $trainType,
        public readonly ?string $destination,
        public int $delayMin,
        public bool $canceled,
        public bool $live,
    ) {}

    public static function fromStop(HistoricStop $stop): self
    {
        $trip = new self(
            $stop->planned,
            $stop->trainType,
            $stop->destination,
            $stop->delayMin,
            $stop->canceled,
            HistoricStop::LIVE === $stop->source,
        );
        $trip->addNumber($stop->trainNumber);

        return $trip;
    }

    public function add(HistoricStop $stop): void
    {
        ++$this->parts;
        $this->delayMin = max($this->delayMin, $stop->delayMin);
        $this->canceled = $this->canceled && $stop->canceled;
        $this->live = $this->live || HistoricStop::LIVE === $stop->source;
        $this->addNumber($stop->trainNumber);
    }

    private function addNumber(?string $number): void
    {
        if (null !== $number && !in_array($number, $this->numbers, true)) {
            $this->numbers[] = $number;
        }
    }

    /**
     * Problem in the sense of docs/PLAN.md 5.1: cancelled or at least six minutes late.
     */
    public function isProblem(): bool
    {
        return $this->canceled || $this->delayMin >= 6;
    }

    /**
     * @param list<HistoricStop> $stops
     *
     * @return list<self> in the order of the first part
     */
    public static function group(array $stops): array
    {
        $trips = [];
        foreach ($stops as $stop) {
            $key =
                $stop->planned->format('Y-m-d H:i') . '|' . ($stop->trainType ?? '') . '|' . ($stop->destination ?? '');
            $trip = $trips[$key] ?? null;
            if (null === $trip) {
                $trips[$key] = self::fromStop($stop);
                continue;
            }
            $trip->add($stop);
        }

        return array_values($trips);
    }
}
