<?php

declare(strict_types=1);

namespace App\Timetable;

use DateTimeImmutable;
use Exception;

/**
 * Reads answers of the DB OpenBoards API (POST /departures, POST /arrivals) into ParsedStop objects.
 *
 * Field names follow the specification in docs/OpenBoards-1.0.3.json. Stop id is the journey id, shared by the
 * departure and the arrival of a journey at this station.
 */
final class BoardParser
{
    /** Time types that carry a forecast or a real time instead of the schedule */
    private const array CHANGED_TIME_TYPES = ['PREVIEW', 'REAL'];

    public function parseDepartures(string $json): Board
    {
        return $this->parse($json, 'departures');
    }

    public function parseArrivals(string $json): Board
    {
        return $this->parse($json, 'arrivals');
    }

    private function parse(string $json, string $list): Board
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (Exception) {
            return new Board();
        }
        if (!is_array($data)) {
            return new Board();
        }

        $names = BoardLookup::stopPlaceNames($data['stopPlaces'] ?? null);
        $operators = BoardLookup::operators($data['administrations'] ?? null);
        $stops = [];
        foreach (JsonValue::listOf($data[$list] ?? null) as $entry) {
            $stop = 'departures' === $list
                ? self::departure($entry, $names, $operators)
                : self::arrival($entry, $names, $operators);
            if (null !== $stop) {
                $stops[] = $stop;
            }
        }

        $truncated = array_values(array_filter(
            JsonValue::listOf(JsonValue::at($data, 'meta', 'truncatedTransportTypes')),
            is_string(...),
        ));

        return new Board($stops, $truncated);
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $operators
     */
    private static function departure(mixed $entry, array $names, array $operators): ?ParsedStop
    {
        $common = self::common($entry, $names, $operators);
        if (null === $common) {
            return null;
        }

        return new ParsedStop(
            ...$common,
            depPlanned: JsonValue::time(JsonValue::at($entry, 'timeSchedule')),
            depChanged: self::changedTime($entry),
            depStatus: self::status($entry),
            depTimeType: JsonValue::string(JsonValue::at($entry, 'timeType')),
        );
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $operators
     */
    private static function arrival(mixed $entry, array $names, array $operators): ?ParsedStop
    {
        $common = self::common($entry, $names, $operators);
        if (null === $common) {
            return null;
        }

        return new ParsedStop(
            ...$common,
            arrPlanned: JsonValue::time(JsonValue::at($entry, 'timeSchedule')),
            arrChanged: self::changedTime($entry),
            arrStatus: self::status($entry),
            arrTimeType: JsonValue::string(JsonValue::at($entry, 'timeType')),
        );
    }

    /**
     * Fields shared by departures and arrivals.
     *
     * @param array<string, string> $names
     * @param array<string, string> $operators
     *
     * @return array<string, string|null>|null
     */
    private static function common(mixed $entry, array $names, array $operators): ?array
    {
        $id = JsonValue::string(JsonValue::at($entry, 'journeyId'));
        if (null === $id) {
            return null;
        }
        $administration = JsonValue::string(JsonValue::at($entry, 'transport', 'administrationId'));

        return [
            'id' => $id,
            'eva' => JsonValue::string(JsonValue::at($entry, 'evaNumber')),
            'trainType' => JsonValue::string(JsonValue::at($entry, 'transport', 'category')),
            'trainNumber' => JsonValue::string(JsonValue::at($entry, 'transport', 'journeyNumber')),
            'trainOwner' => null === $administration ? null : $operators[$administration] ?? null,
            'line' => JsonValue::string(JsonValue::at($entry, 'transport', 'line', 'name')),
            'origin' =>
                $names[JsonValue::string(JsonValue::at($entry, 'journeyInfo', 'origin', 'evaNumber')) ?? ''] ?? null,
            'destination' =>
                $names[JsonValue::string(JsonValue::at($entry, 'journeyInfo', 'destination', 'evaNumber')) ?? '']
                    ?? null,
            'platformPlanned' => JsonValue::string(JsonValue::at($entry, 'platformSchedule', 'name')),
            'platformChanged' => JsonValue::string(JsonValue::at($entry, 'platform', 'name')),
        ];
    }

    /** "time" is the best known time; only a forecast or a real time counts as change */
    private static function changedTime(mixed $entry): ?DateTimeImmutable
    {
        $type = JsonValue::string(JsonValue::at($entry, 'timeType'));

        return in_array($type, self::CHANGED_TIME_TYPES, true) ? JsonValue::time(JsonValue::at($entry, 'time')) : null;
    }

    /** c = cancelled (also a cancelled additional stop), a = additional, null = regular */
    private static function status(mixed $entry): ?string
    {
        if (true === JsonValue::at($entry, 'cancelled')) {
            return 'c';
        }

        return true === JsonValue::at($entry, 'additional') ? 'a' : null;
    }
}
