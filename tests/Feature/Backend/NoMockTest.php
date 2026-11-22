<?php

/**
 * No page may read sample rows any more.
 *
 * Every list the pages render now comes from the server: news rows, accounts, contents, metrics,
 * and the templates the client still owns. A `mock/` import reappearing is how a screen silently
 * goes back to showing invented data.
 */
$pages = ['dashboard', 'content', 'accounts', 'analytics'];

test('the mock folder is gone entirely', function () {
    expect(resource_path('js/mock'))->not->toBeDirectory();
});

test('no file imports from the mock folder', function () {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(resource_path('js'), FilesystemIterator::SKIP_DOTS)
    );

    foreach ($files as $file) {
        if (! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        expect(file_get_contents($file->getPathname()))->not->toContain('@/mock/');
    }
});

test('no page reads sample rows any more', function () use ($pages) {
    foreach ($pages as $page) {
        $file = file_get_contents(resource_path("js/pages/{$page}.tsx"));

        expect($file)->not->toContain('MOCK_CONTENTS')
            ->and($file)->not->toContain('MOCK_PUBLICATIONS')
            ->and($file)->not->toContain('MOCK_ACCOUNT_ROWS')
            ->and($file)->not->toContain('MOCK_METRICS')
            ->and($file)->not->toContain('MOCK_NEWS')
            ->and($file)->not->toContain('SAMPLE_LAST_DAY');
    }
});

test('the create page reads news and templates from their real sources', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('CreateFlowProps')
        ->and($page)->toContain('news: NewsItem[]')
        // The client catalogue stays as the compatibility fallback; reference posts arrive as a prop.
        ->and($page)->toContain("from '@/configs/templates'")
        ->and($page)->toContain('instagramPosts: InstagramPost[]');
});
