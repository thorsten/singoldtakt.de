<?php

declare(strict_types=1);

namespace App\Connection;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The change stations of the configuration, in their order.
 */
final readonly class Hubs
{
    /** @var list<Hub> */
    public array $all;

    /**
     * @param list<array<string, mixed>> $hubs
     */
    public function __construct(#[Autowire('%app.hubs%')] array $hubs)
    {
        $this->all = array_map(
            static fn(array $hub): Hub => new Hub(
                self::text($hub, 'key'),
                self::text($hub, 'name'),
                self::text($hub, 'eva'),
                self::windows($hub['windows'] ?? null),
            ),
            $hubs,
        );
    }

    /**
     * @return list<string>
     */
    public function evas(): array
    {
        return array_map(static fn(Hub $hub): string => $hub->eva, $this->all);
    }

    /**
     * @param array<string, mixed> $hub
     */
    private static function text(array $hub, string $key): string
    {
        $value = $hub[$key] ?? null;

        return is_string($value) && '' !== $value
            ? $value
            : throw new \InvalidArgumentException(sprintf('app.hubs: "%s" missing.', $key));
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private static function windows(mixed $windows): array
    {
        $result = [];
        foreach (is_array($windows) ? $windows : [] as $window) {
            if (!is_array($window) || !is_int($window[0] ?? null) || !is_int($window[1] ?? null)) {
                throw new \InvalidArgumentException('app.hubs: windows need pairs of minutes.');
            }
            $result[] = [$window[0], $window[1]];
        }

        return $result;
    }
}
