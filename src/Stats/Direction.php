<?php

declare(strict_types=1);

namespace App\Stats;

/**
 * Trains with the destination Augsburg Hbf run north, all others south, including trains that end here (they come
 * from Augsburg). The same split as the pre-analysis (docs/PLAN.md section 6).
 */
final class Direction
{
    public const string NORTH_DESTINATION = 'Augsburg Hbf';
    public const string AUGSBURG = 'augsburg';
    public const string SOUTH = 'sued';

    public static function of(?string $destination): string
    {
        return self::NORTH_DESTINATION === $destination ? self::AUGSBURG : self::SOUTH;
    }
}
