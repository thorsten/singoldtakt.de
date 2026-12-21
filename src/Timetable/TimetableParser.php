<?php

declare(strict_types=1);

namespace App\Timetable;

use DateTimeImmutable;
use DateTimeZone;
use SimpleXMLElement;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads an answer of the DB Timetables API (plan, fchg, rchg) into ParsedStop objects.
 *
 * Taken over from starter/src/TimetableParser.php. The field names stem from the documentation and
 * still have to be checked against real answers (docs/PLAN.md, 3.1).
 */
final readonly class TimetableParser
{
    private DateTimeZone $local;
    private DateTimeZone $utc;

    public function __construct(#[Autowire('%app.timezone%')] string $timezone = 'Europe/Berlin')
    {
        $this->local = new DateTimeZone($timezone);
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ParsedStop>
     */
    public function parse(string $xml, string $fallbackEva = ''): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (false === $doc) {
            return [];
        }

        $station = self::attr($doc, 'station');
        $stops = [];
        foreach ($doc->s as $s) {
            $id = self::attr($s, 'id');
            if (null === $id) {
                continue;
            }

            $tl = $s->tl[0] ?? null;
            $ar = $s->ar[0] ?? null;
            $dp = $s->dp[0] ?? null;

            $stops[] = new ParsedStop(
                id: $id,
                eva: self::attr($s, 'eva') ?? ('' !== $fallbackEva ? $fallbackEva : null),
                trainType: self::attr($tl, 'c'),
                trainNumber: self::attr($tl, 'n'),
                trainOwner: self::attr($tl, 'o'),
                line: self::attr($dp, 'l') ?? self::attr($ar, 'l'),
                origin: StationPath::first(self::attr($ar, 'ppth')) ?? StationPath::originHere(
                    $ar,
                    self::attr($dp, 'ppth'),
                    $station,
                ),
                destination: StationPath::last(self::attr($dp, 'ppth')) ?? StationPath::destinationHere(
                    $dp,
                    self::attr($ar, 'ppth'),
                    $station,
                ),
                platformPlanned: self::attr($dp, 'pp') ?? self::attr($ar, 'pp'),
                platformChanged: self::attr($dp, 'cp') ?? self::attr($ar, 'cp'),
                arrPlanned: $this->time(self::attr($ar, 'pt')),
                arrChanged: $this->time(self::attr($ar, 'ct')),
                arrStatus: self::attr($ar, 'cs'),
                depPlanned: $this->time(self::attr($dp, 'pt')),
                depChanged: $this->time(self::attr($dp, 'ct')),
                depStatus: self::attr($dp, 'cs'),
            );
        }

        return $stops;
    }

    private static function attr(?SimpleXMLElement $el, string $name): ?string
    {
        $value = null === $el ? '' : trim((string) ($el[$name] ?? ''));

        return '' === $value ? null : $value;
    }

    /** The API sends local times as YYMMDDHHMM, e.g. 2612210700; stored in UTC. */
    private function time(?string $raw): ?DateTimeImmutable
    {
        if (null === $raw || 1 !== preg_match('/^\d{10}$/', $raw)) {
            return null;
        }
        $local = DateTimeImmutable::createFromFormat('!ymdHi', $raw, $this->local);

        return false === $local ? null : $local->setTimezone($this->utc);
    }
}
