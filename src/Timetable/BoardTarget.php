<?php

declare(strict_types=1);

namespace App\Timetable;

/**
 * Where a board request goes and how its answer is stored. The home station keeps its plain ids and endpoints; the
 * change stations (Augsburg Hbf, Buchloe) prefix both, because the same journey stops at both and would otherwise share a row.
 */
final readonly class BoardTarget
{
    /**
     * @param list<string> $transportTypes empty = all rail transports (the API default)
     */
    public function __construct(
        public string $eva,
        public string $idPrefix = '',
        public string $logSuffix = '',
        public bool $keepRaw = false,
        public array $transportTypes = [],
    ) {}

    public static function hub(string $eva, array $transportTypes): self
    {
        return new self(
            $eva,
            $eva . ':',
            '@' . $eva,
            false,
            array_values(array_filter($transportTypes, is_string(...))),
        );
    }
}
