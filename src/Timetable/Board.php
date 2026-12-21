<?php

declare(strict_types=1);

namespace App\Timetable;

/**
 * Parsed departure or arrival board.
 */
final readonly class Board
{
    /**
     * @param list<ParsedStop> $stops
     * @param list<string> $truncatedTransportTypes transport types cut off at maxEntriesPerTransportType
     */
    public function __construct(
        public array $stops = [],
        public array $truncatedTransportTypes = [],
    ) {}
}
