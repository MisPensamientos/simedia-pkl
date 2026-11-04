<?php

namespace App\Support;

/**
 * The province list the account setup wizard offers.
 *
 * The account row stores the province's `name`, so validation and the picker both read from the
 * same config entry rather than keeping a second copy of the list.
 */
final class Provinces
{
    /**
     * @return list<array{id: string, name: string, island: string}>
     */
    public static function all(): array
    {
        $provinces = config('regions.provinces', []);

        return is_array($provinces) ? array_values($provinces) : [];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_values(array_map(
            static fn (array $province): string => (string) $province['name'],
            self::all(),
        ));
    }

    public static function isValid(string $name): bool
    {
        return in_array($name, self::names(), true);
    }

    /**
     * Provinces grouped by island, in the order the catalogue already has them.
     *
     * @return array<string, list<string>>
     */
    public static function byIsland(): array
    {
        $grouped = [];

        foreach (self::all() as $province) {
            $grouped[$province['island']][] = $province['name'];
        }

        return $grouped;
    }
}
