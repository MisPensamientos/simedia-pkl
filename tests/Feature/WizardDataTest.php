<?php

test('wizard rules library exposes the three step names in english', function () {
    $file = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($file)->toContain("['Media', 'Detail', 'Publication']")
        ->and($file)->not->toContain("'Publikasi'")
        ->and($file)->not->toContain("'Judul cover'");
});

test('wizard types keep the api field names for the save payload', function () {
    $file = file_get_contents(resource_path('js/types/wizard.ts'));

    foreach (['content_type', 'media_url', 'news_source', 'text_style', 'slide_framings', 'draft_ready'] as $field) {
        expect($file)->toContain($field);
    }
});

test('text style fields are labelled in english with a percent range', function () {
    $file = file_get_contents(resource_path('js/lib/text-style.ts'));

    foreach (['Cover title', 'Opening text', 'Point title', 'Explanation', 'CTA text'] as $label) {
        expect($file)->toContain("label: '{$label}'");
    }

    expect($file)->toContain('minPercent: 85')
        ->and($file)->toContain('maxPercent: 120');
});

test('mock wizard data uses english copy and local assets', function () {
    $file = file_get_contents(resource_path('js/mock/wizard.ts'));

    expect($file)->not->toContain('Berita')
        ->and($file)->not->toContain('Versi AI')
        ->and($file)->toContain("'/mock/news-1-a.svg'")
        ->and($file)->not->toContain('https://contoh.invalid');
});

test('mock assets exist for every referenced image', function () {
    foreach (['ai-1.svg', 'news-1-a.svg', 'news-2-a.svg', 'news-3-a.svg'] as $asset) {
        expect(public_path('mock/'.$asset))->toBeFile();
    }
});
