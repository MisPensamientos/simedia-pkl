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

test('the client catalogue uses english copy and no sample files', function () {
    $file = file_get_contents(resource_path('js/configs/instagram-posts.ts'));

    // The picker shows a text card per post, so the catalogue carries no image path and nothing
    // that would point at a sample file which no longer exists.
    expect($file)->not->toContain('Berita')
        ->and($file)->not->toContain('Versi AI')
        ->and($file)->not->toContain('/mock/')
        ->and($file)->not->toContain('https://contoh.invalid')
        ->and(substr_count($file, 'imageUrls: []'))->toBe(5);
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

test('no sample art is left in public', function () {
    // Brand logos stay; the sample news and AI artwork is gone, so nothing may point at it.
    expect(public_path('mock/ai-1.svg'))->not->toBeFile()
        ->and(public_path('mock/news-1-a.svg'))->not->toBeFile()
        ->and(public_path('mock/avatar-generic.svg'))->not->toBeFile();
});

test('a new draft carries its account template instead of saving null', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    // Without this every saved draft stored `template_id: null`, so nothing downstream could show
    // the design the post was written for — the grid fell back to the raw photo.
    expect($file)->toContain('account?.template_id ?? null')
        ->and($file)->toContain('templateId,')
        // The save payload's target is what persists it, so it must read the draft's template.
        ->and($page)->toContain('template_id: draft.templateId');
});

test('editing a saved draft restores its opening, category, slide copy and text sizes', function () {
    $file = file_get_contents(resource_path('js/lib/wizard.ts'));

    // Without these the edit screen opens with an empty cover opening and empty slides, and saving
    // replaces the operator's text with blanks.
    expect($file)->toContain('version?.supporting_text')
        ->and($file)->toContain('version?.cover_category')
        ->and($file)->toContain('version?.slide_headlines')
        ->and($file)->toContain('version?.slide_bodies')
        ->and($file)->toContain('normalizeTextStyle(content.text_style)');
});
