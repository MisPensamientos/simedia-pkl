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
     * @return list<array{id: string, name: string, island: string, keywords?: list<string>, feed?: string, feeds?: list<string>}>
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

    public static function idForName(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        foreach (self::all() as $province) {
            if ($province['name'] === $name) {
                return (string) $province['id'];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string|null>  $names
     * @return list<string>
     */
    public static function idsForNames(array $names): array
    {
        $lookup = array_flip(array_values(array_filter(
            $names,
            static fn (?string $name): bool => is_string($name) && $name !== '',
        )));

        if ($lookup === []) {
            return [];
        }

        $ids = [];

        foreach (self::all() as $province) {
            if (isset($lookup[$province['name']])) {
                $ids[] = (string) $province['id'];
            }
        }

        return $ids;
    }

    /**
     * The publisher desk that covers this province, when one exists.
     *
     * Antara runs a regional site per province, and its RSS is the only source found that reliably
     * carries local stories; a province without one still gets an edition, built from the national
     * wire by its keywords.
     */
    /**
     * Every regional RSS configured for this province: the Antara desk first, then Detik and
     * Tribunnews regional feeds. Duplicates are dropped because some desks cover two provinces.
     *
     * @return list<string>
     */
    public static function feedsFor(string $name): array
    {
        $urls = [];

        foreach (self::all() as $province) {
            if ($province['name'] !== $name) {
                continue;
            }

            $feed = $province['feed'] ?? null;

            if (is_string($feed) && $feed !== '') {
                $urls[] = $feed;
            }

            foreach (($province['feeds'] ?? []) as $url) {
                if (is_string($url) && $url !== '') {
                    $urls[] = $url;
                }
            }
        }

        return array_values(array_unique($urls));
    }

    public static function feedFor(string $name): ?string
    {
        foreach (self::all() as $province) {
            if ($province['name'] === $name) {
                $feed = $province['feed'] ?? null;

                return is_string($feed) && $feed !== '' ? $feed : null;
            }
        }

        return null;
    }

    public static function isValid(string $name): bool
    {
        return in_array($name, self::names(), true);
    }

    /**
     * The words an article must carry to belong to this province's local edition.
     *
     * The national feeds have no province field, so the refresh matches on the headline and URL.
     * An unknown name yields no keywords, which means no article is kept for it rather than every
     * article being kept.
     *
     * @return list<string>
     */
    public static function keywordsFor(string $name): array
    {
        foreach (self::all() as $province) {
            if ($province['name'] === $name) {
                $keywords = $province['keywords'] ?? [];

                return is_array($keywords) ? array_values(array_filter($keywords, 'is_string')) : [];
            }
        }

        return [];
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
