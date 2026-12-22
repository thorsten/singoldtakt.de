<?php

declare(strict_types=1);

namespace App\Connection;

/**
 * A change station on the way to München (config app.hubs): Augsburg Hbf, Buchloe. Its stops are stored with the
 * prefix "<eva>:", because the same journey stops at the home station too and would otherwise share a row.
 */
final readonly class Hub
{
    /**
     * @param list<array{0: int, 1: int}> $windows minutes from now the collector asks for
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $eva,
        public array $windows,
    ) {}

    public function prefix(): string
    {
        return $this->eva . ':';
    }
}
