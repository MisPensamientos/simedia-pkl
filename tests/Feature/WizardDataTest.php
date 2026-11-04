<?php

use App\Models\NewsItem;
use Database\Seeders\DemoNewsSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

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

    expect($file)->toContain('minPercent: 1')
        ->and($file)->toContain('maxPercent: 100');
});

test('the client catalogue uses english copy and local assets', function () {
    $file = file_get_contents(resource_path('js/configs/instagram-posts.ts'));

    expect($file)->not->toContain('Berita')
        ->and($file)->not->toContain('Versi AI')
        ->and($file)->toContain("'/mock/")
        ->and($file)->not->toContain('https://contoh.invalid');
});

test('the demo news seed fills both scopes', function () {
    $this->seed([DemoUserSeeder::class, DemoNewsSeeder::class]);

    // News is a server list now, so its sample rows live in the seeder rather than a client fixture.
    expect(NewsItem::query()->where('scope', 'national')->count())->toBe(6)
        ->and(NewsItem::query()->where('scope', 'local')->count())->toBe(6);

    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));

    expect($types)->toContain("scope: 'national' | 'local'");
});

test('the switch primitive is built on base ui', function () {
    $switch = file_get_contents(resource_path('js/components/ui/switch.tsx'));

    expect($switch)->toContain('SwitchPrimitive.Root')
        ->and($switch)->toContain('SwitchPrimitive.Thumb')
        ->and($switch)->toContain('data-slot="switch"')
        ->and($switch)->not->toContain('#');
});

test('mock assets exist for every referenced image', function () {
    foreach (['ai-1.svg', 'news-1-a.svg', 'news-2-a.svg', 'news-3-a.svg'] as $asset) {
        expect(public_path('mock/'.$asset))->toBeFile();
    }
});
