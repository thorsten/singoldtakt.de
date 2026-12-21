<?php

declare(strict_types=1);

namespace App\Timetable;

use SimpleXMLElement;

/**
 * Origin and destination of a train from the planned path ("ppth": station names separated by "|").
 */
final class StationPath
{
    public static function first(?string $path): ?string
    {
        return self::parts($path)[0] ?? null;
    }

    public static function last(?string $path): ?string
    {
        $parts = self::parts($path);

        return [] === $parts ? null : $parts[count($parts) - 1];
    }

    /**
     * A train that starts here has a departure with a path but no arrival; its origin is this station.
     */
    public static function originHere(?SimpleXMLElement $arrival, ?string $departurePath, ?string $station): ?string
    {
        return null === $arrival && null !== $departurePath ? $station : null;
    }

    /**
     * A train that ends here has an arrival with a path but no departure; like the archive, its destination is this
     * station. Only from plan data (an arrival with a path), so a change answer never sets it on its own.
     */
    public static function destinationHere(
        ?SimpleXMLElement $departure,
        ?string $arrivalPath,
        ?string $station,
    ): ?string {
        return null === $departure && null !== $arrivalPath ? $station : null;
    }

    /**
     * @return list<string>
     */
    private static function parts(?string $path): array
    {
        if (null === $path) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode('|', $path)),
            static fn(string $part): bool => '' !== $part,
        ));
    }
}
