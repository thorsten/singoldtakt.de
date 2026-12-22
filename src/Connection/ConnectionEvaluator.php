<?php

declare(strict_types=1);

namespace App\Connection;

use App\Entity\Stop;

/**
 * Evaluates the changes at one change station, Augsburg Hbf or Buchloe (docs/DECISIONS.md, "Anschluss in Augsburg:
 * Regeln"):
 *  - hin: a train from Schwabmünchen that reaches the change station afterwards, then the first regional train to
 *    München that leaves at least CHANGE_MINUTES after the planned arrival;
 *  - rueck: a regional train from München arriving at the change station, then the first train that stops in
 *    Schwabmünchen afterwards.
 * Reached if the planned connection runs and leaves at least CHANGE_MINUTES after the actual arrival; otherwise the
 * passenger takes the first train that still works.
 */
final readonly class ConnectionEvaluator
{
    public const int CHANGE_MINUTES = ChangeRule::CHANGE_MINUTES;

    /**
     * @param list<Stop> $home stops of Schwabmünchen
     * @param list<Stop> $hub  stops of the change station (ids carry the prefix "<eva>:")
     *
     * @return list<Connection> ordered by planned arrival in Augsburg
     */
    public function evaluate(array $home, array $hub, string $hubPrefix): array
    {
        $homeById = [];
        foreach ($home as $stop) {
            $homeById[$stop->id] = $stop;
        }
        $hubById = [];
        foreach ($hub as $stop) {
            $hubById[$stop->id] = $stop;
        }

        $toMunich = array_values(array_filter(
            $hub,
            static fn(Stop $stop): bool => (
                null !== $stop->depPlanned
                && str_starts_with($stop->destination ?? '', 'München')
            ),
        ));
        // Departures in Augsburg of journeys that arrive in Schwabmünchen afterwards
        $toHome = array_values(array_filter($hub, static function (Stop $stop) use ($homeById, $hubPrefix): bool {
            $there = $homeById[substr($stop->id, strlen($hubPrefix))] ?? null;

            return null !== $stop->depPlanned && null !== $there?->arrPlanned && $there->arrPlanned > $stop->depPlanned;
        }));

        $connections = [];
        foreach ($home as $stop) {
            $arrival = $hubById[$hubPrefix . $stop->id] ?? null;
            // Only trains that reach the change station after Schwabmünchen
            if (
                null === $stop->depPlanned
                || null === $arrival?->arrPlanned
                || $arrival->arrPlanned <= $stop->depPlanned
            ) {
                continue;
            }
            $connections[] = ChangeRule::change(Connection::TO_MUNICH, $stop, $arrival, $toMunich);
        }
        foreach ($hub as $stop) {
            if (null === $stop->arrPlanned || !str_starts_with($stop->origin ?? '', 'München')) {
                continue;
            }
            $connections[] = ChangeRule::change(Connection::FROM_MUNICH, $stop, $stop, $toHome);
        }
        usort($connections, static fn(Connection $a, Connection $b): int => $a->arrivalPlanned <=> $b->arrivalPlanned);

        return $connections;
    }
}
