<?php

declare(strict_types=1);

namespace App\Timetable;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Typed access to decoded JSON, which is mixed by nature.
 */
final class JsonValue
{
    public static function at(mixed $data, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    /**
     * @return list<mixed>
     */
    public static function listOf(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    public static function string(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }

    /** ISO 8601 with offset, stored in UTC */
    public static function time(mixed $value): ?DateTimeImmutable
    {
        $raw = self::string($value);
        if (null === $raw) {
            return null;
        }
        try {
            return new DateTimeImmutable($raw)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }
}
