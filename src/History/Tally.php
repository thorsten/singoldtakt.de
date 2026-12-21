<?php

declare(strict_types=1);

namespace App\History;

/**
 * Counter for trips, problems and cancellations of one group.
 */
final class Tally
{
    public int $trips = 0;
    public int $problems = 0;
    public int $canceled = 0;

    public function count(Trip $trip): void
    {
        ++$this->trips;
        $this->problems += $trip->isProblem() ? 1 : 0;
        $this->canceled += $trip->canceled ? 1 : 0;
    }

    public function problemRate(): float
    {
        return 0 === $this->trips ? 0.0 : (100 * $this->problems) / $this->trips;
    }

    public function cancelRate(): float
    {
        return 0 === $this->trips ? 0.0 : (100 * $this->canceled) / $this->trips;
    }
}
