<?php

/**
 * The sample modules the backend replaced.
 *
 * `mock/wizard.ts` stays: templates, news, and reference posts are client-side catalogues the
 * server does not own. Everything else was a stand-in for stored data and is gone now.
 */
$mockModules = ['accounts', 'analytics', 'content'];
$pages = ['dashboard', 'content', 'accounts', 'analytics', 'create'];

test('the sample modules the backend replaced are gone', function () use ($mockModules) {
    foreach ($mockModules as $module) {
        expect(resource_path("js/mock/{$module}.ts"))->not->toBeFile();
    }
});

test('no page imports a sample module', function () use ($pages) {
    foreach ($pages as $page) {
        $file = file_get_contents(resource_path("js/pages/{$page}.tsx"));

        expect($file)->not->toContain("from '@/mock/accounts'")
            ->and($file)->not->toContain("from '@/mock/analytics'")
            ->and($file)->not->toContain("from '@/mock/content'");
    }
});

test('no page reads sample rows any more', function () use ($pages) {
    foreach ($pages as $page) {
        $file = file_get_contents(resource_path("js/pages/{$page}.tsx"));

        expect($file)->not->toContain('MOCK_CONTENTS')
            ->and($file)->not->toContain('MOCK_PUBLICATIONS')
            ->and($file)->not->toContain('MOCK_ACCOUNT_ROWS')
            ->and($file)->not->toContain('MOCK_METRICS')
            ->and($file)->not->toContain('SAMPLE_LAST_DAY');
    }
});
