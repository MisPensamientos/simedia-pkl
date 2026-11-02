<?php

test('sample rows reference only mock assets that exist', function () {
    $mock = file_get_contents(resource_path('js/mock/content.ts'));

    expect($mock)->toContain('export const MOCK_CONTENTS')
        ->and($mock)->toContain('export const MOCK_PUBLICATIONS')
        ->and($mock)->toContain('MOCK_ACCOUNTS')
        ->and($mock)->not->toContain('/api/v1')
        ->and($mock)->not->toContain('https://');

    preg_match_all("#'(/mock/[a-z0-9-]+\\.svg)'#", $mock, $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach (array_unique($matches[1]) as $asset) {
        expect(public_path(ltrim($asset, '/')))->toBeFile();
    }
});

test('sample rows carry versions so every caption renders', function () {
    $mock = file_get_contents(resource_path('js/mock/content.ts'));

    // Content has no caption of its own; it lives on the selected version.
    expect($mock)->toContain('versions:')
        ->and($mock)->toContain('selected_version_id')
        ->and($mock)->toContain('caption:')
        ->and(substr_count($mock, "status: 'Draft'"))->toBe(8)
        ->and(substr_count($mock, "state: 'PUBLISHED'"))->toBe(12);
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
