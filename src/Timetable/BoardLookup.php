<?php

declare(strict_types=1);

namespace App\Timetable;

/**
 * Lookup tables of a board answer: OpenBoards deduplicates stop places and administrations into global lists.
 */
final class BoardLookup
{
    /**
     * German name of every stop place, by eva number.
     *
     * @return array<string, string>
     */
    public static function stopPlaceNames(mixed $stopPlaces): array
    {
        $names = [];
        foreach (JsonValue::listOf($stopPlaces) as $place) {
            $eva = JsonValue::string(JsonValue::at($place, 'evaNumber'));
            $localized = JsonValue::listOf(JsonValue::at($place, 'localizedNames'));
            $german = array_filter(
                $localized,
                static fn(mixed $name): bool => 'deu' === JsonValue::at($name, 'language'),
            );
            $name = JsonValue::string(JsonValue::at(array_values($german)[0] ?? $localized[0] ?? null, 'name'));
            if (null !== $eva && null !== $name) {
                $names[$eva] = $name;
            }
        }

        return $names;
    }

    /**
     * Operator code of every administration, by administration id.
     *
     * @return array<string, string>
     */
    public static function operators(mixed $administrations): array
    {
        $codes = [];
        foreach (JsonValue::listOf($administrations) as $administration) {
            $id = JsonValue::string(JsonValue::at($administration, 'administrationId'));
            $code = JsonValue::string(JsonValue::at($administration, 'operatorCode'));
            if (null !== $id && null !== $code) {
                $codes[$id] = $code;
            }
        }

        return $codes;
    }
}
