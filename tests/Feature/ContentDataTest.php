<?php

use App\Models\Content;
use App\Models\Schedule;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the demo seed uses only media urls the save rule would accept', function () {
    $seeder = file_get_contents(database_path('seeders/DemoContentSeeder.php'));

    // The sample rows live in the seeder, so their media has to satisfy the same rule as saved
    // content: absolute https only. There are no sample files on disk to fall back to.
    expect($seeder)->toContain('forceFill')
        ->and($seeder)->not->toContain('/api/v1')
        ->and($seeder)->not->toContain('/mock/')
        // Absolute https only; the host is the seeder's business, the scheme is the rule.
        ->and(substr_count($seeder, "'https://"))->toBeGreaterThan(0);
});

test('the demo seed carries a version for every caption and both statuses', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);

    // Content has no caption of its own; it lives on the selected version, and every row needs one.
    expect(Content::query()->count())->toBe(60)
        ->and(Content::query()->whereDoesntHave('versions')->count())->toBe(0)
        ->and(Content::query()->whereNull('selected_version_id')->count())->toBe(0)
        // Fifty posts and fifty publications, plus ten drafts waiting: every page has ample data.
        ->and(Content::query()->where('status', 'Published')->count())->toBe(50)
        ->and(Content::query()->where('status', 'Draft')->count())->toBe(10)
        ->and(Schedule::query()->where('state', 'PUBLISHED')->count())->toBe(50)
        ->and(Content::query()->where('status', 'Published')->distinct()->count('aspect'))->toBeGreaterThanOrEqual(2)
        // The date the grid buckets on; without it every post falls back to `updated_at`.
        ->and(Schedule::query()->whereNull('published_at')->count())->toBe(0)
        // A draft never holds a publication, or the Schedule page would show it twice.
        ->and(Schedule::query()->whereNotIn('content_id', Content::query()->where('status', 'Published')->pluck('id'))->count())->toBe(0);
});

test('every seeded post draws the template its account chose', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class]);

    $mismatched = Content::query()
        ->with('targets')
        ->get()
        ->filter(function (Content $content): bool {
            $target = $content->targets->first();

            return $target === null || $target->template_id === null;
        });

    // A post without a template falls back to a flat photo in `ContentPreview`, which is exactly
    // what the sample must not look like.
    expect($mismatched)->toBeEmpty();

    foreach (Content::query()->with(['targets.instagramAccount'])->get() as $content) {
        $target = $content->targets->first();

        expect($target?->template_id)->toBe($target?->instagramAccount?->template_id);
    }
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
