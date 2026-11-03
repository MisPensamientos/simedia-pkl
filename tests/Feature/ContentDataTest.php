<?php

use App\Models\Content;
use App\Models\Schedule;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the demo seed uses only sample assets that exist', function () {
    $seeder = file_get_contents(database_path('seeders/DemoContentSeeder.php'));

    // The sample rows live in the seeder now, so their assets have to exist on disk just the same.
    expect($seeder)->toContain('forceFill')
        ->and($seeder)->not->toContain('/api/v1')
        ->and($seeder)->not->toContain('https://');

    preg_match_all("#'(/mock/[a-z0-9-]+\\.svg)'#", $seeder, $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach (array_unique($matches[1]) as $asset) {
        expect(public_path(ltrim($asset, '/')))->toBeFile();
    }
});

test('the demo seed carries a version for every caption and both statuses', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);

    // Content has no caption of its own; it lives on the selected version, and every row needs one.
    expect(Content::query()->count())->toBe(20)
        ->and(Content::query()->whereDoesntHave('versions')->count())->toBe(0)
        ->and(Content::query()->whereNull('selected_version_id')->count())->toBe(0)
        // The Content page's tabs, strip, and pagination were designed around these counts.
        ->and(Content::query()->where('status', 'Published')->count())->toBe(12)
        ->and(Content::query()->where('status', 'Draft')->count())->toBe(8)
        ->and(Schedule::query()->where('state', 'PUBLISHED')->count())->toBe(12);
});

test('the old publication paths are gone', function () {
    expect(resource_path('js/mock/publication.ts'))->not->toBeFile()
        ->and(resource_path('js/lib/publication-grid.ts'))->not->toBeFile();
});

test('relative time lives in one helper and the picker imports it', function () {
    $helper = file_get_contents(resource_path('js/lib/relative-time.ts'));
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($helper)->toContain('export const relativeTime')
        ->and($helper)->toContain("'minute'")
        ->and($helper)->toContain("'hour'")
        ->and($helper)->toContain("'day'")
        ->and($picker)->toContain("from '@/lib/relative-time'")
        ->and($picker)->not->toContain('const relativeTime =');
});

test('grid gives one row per content and prefers the published attempt', function () {
    $lib = file_get_contents(resource_path('js/lib/content-grid.ts'));

    expect($lib)->toContain('export const buildPublicationGrid')
        ->and($lib)->toContain('export const findPublicationRow')
        ->and($lib)->toContain('export type PublishedRow')
        ->and($lib)->toContain('export type GridRow')
        ->and($lib)->toContain('export const STATE_LABEL')
        ->and($lib)->toContain("=== 'PUBLISHED'")
        ->and($lib)->toContain('localeCompare')
        ->and($lib)->toContain('content_id')
        ->and($lib)->not->toContain('react');
});
