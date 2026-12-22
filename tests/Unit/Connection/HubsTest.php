<?php

declare(strict_types=1);

namespace App\Tests\Unit\Connection;

use App\Connection\Hubs;
use PHPUnit\Framework\TestCase;

/**
 * The change stations of the configuration (config/packages/singoldtakt.yaml, app.hubs).
 */
final class HubsTest extends TestCase
{
    public function testReadsTheConfiguration(): void
    {
        $hubs = new Hubs([
            ['key' => 'augsburg', 'name' => 'Augsburg Hbf', 'eva' => '8000013', 'windows' => [[-120, -30], [-30, 60]]],
            ['key' => 'buchloe', 'name' => 'Buchloe', 'eva' => '8000057', 'windows' => [[-120, 60]]],
        ]);

        static::assertSame(['8000013', '8000057'], $hubs->evas());
        static::assertSame('8000057:', $hubs->all[1]->prefix());
        static::assertSame([[-120, 60]], $hubs->all[1]->windows);
    }

    /**
     * @param list<array<string, mixed>> $config
     */
    private static function error(array $config): string
    {
        try {
            new Hubs($config);
        } catch (\InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        return '';
    }

    public function testRejectsBrokenConfigurations(): void
    {
        static::assertSame('app.hubs: "eva" missing.', self::error([[
            'key' => 'buchloe',
            'name' => 'Buchloe',
            'windows' => [],
        ]]));
        static::assertSame('app.hubs: windows need pairs of minutes.', self::error([[
            'key' => 'buchloe',
            'name' => 'Buchloe',
            'eva' => '8000057',
            'windows' => [[-120]],
        ]]));
    }
}
