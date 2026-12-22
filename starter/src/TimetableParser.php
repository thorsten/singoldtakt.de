<?php

declare(strict_types=1);

namespace SingoldTakt;

/**
 * Liest eine Antwort der DB-Timetables-Schnittstelle (plan, fchg, rchg) in einfache Arrays.
 *
 * Ohne Framework und ohne Datenbank, damit sich die Klasse später unverändert in ein
 * Symfony-Projekt übernehmen und mit festen XML-Beispielen testen lässt.
 */
final class TimetableParser
{
    /**
     * @return list<array<string, string|null>> ein Eintrag je Halt; fehlende Angaben sind null
     */
    public function parse(string $xml, string $fallbackEva = ''): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($doc === false) {
            return [];
        }

        $stops = [];
        foreach ($doc->s as $s) {
            $id = self::attr($s, 'id');
            if ($id === null) {
                continue;
            }

            $tl = $s->tl[0] ?? null;
            $ar = $s->ar[0] ?? null;
            $dp = $s->dp[0] ?? null;

            $stops[] = [
                'id' => $id,
                'eva' => self::attr($s, 'eva') ?? ($fallbackEva !== '' ? $fallbackEva : null),
                'train_type' => self::attr($tl, 'c'),
                'train_number' => self::attr($tl, 'n'),
                'train_owner' => self::attr($tl, 'o'),
                'line' => self::attr($dp, 'l') ?? self::attr($ar, 'l'),
                'origin' => self::pathEnd(self::attr($ar, 'ppth'), true),
                'destination' => self::pathEnd(self::attr($dp, 'ppth'), false),
                'platform_planned' => self::attr($dp, 'pp') ?? self::attr($ar, 'pp'),
                'platform_changed' => self::attr($dp, 'cp') ?? self::attr($ar, 'cp'),
                'arr_planned' => self::time(self::attr($ar, 'pt')),
                'arr_changed' => self::time(self::attr($ar, 'ct')),
                'arr_status' => self::attr($ar, 'cs'),
                'dep_planned' => self::time(self::attr($dp, 'pt')),
                'dep_changed' => self::time(self::attr($dp, 'ct')),
                'dep_status' => self::attr($dp, 'cs'),
            ];
        }

        return $stops;
    }

    private static function attr(?\SimpleXMLElement $el, string $name): ?string
    {
        if ($el === null || !isset($el[$name])) {
            return null;
        }
        $value = trim((string) $el[$name]);

        return $value === '' ? null : $value;
    }

    /** Laufweg ist eine mit | getrennte Liste von Bahnhofsnamen. */
    private static function pathEnd(?string $path, bool $first): ?string
    {
        if ($path === null) {
            return null;
        }
        $parts = array_values(array_filter(array_map('trim', explode('|', $path)), static fn (string $p): bool => $p !== ''));
        if ($parts === []) {
            return null;
        }

        return $first ? $parts[0] : $parts[count($parts) - 1];
    }

    /** Die Schnittstelle liefert Zeiten als JJMMTTHHMM in Ortszeit, z. B. 2612210700. */
    private static function time(?string $raw): ?string
    {
        if ($raw === null || !preg_match('/^\d{10}$/', $raw)) {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('!ymdHi', $raw, new \DateTimeZone('Europe/Berlin'));

        return $dt === false ? null : $dt->format('Y-m-d H:i:s');
    }
}
