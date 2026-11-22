<?php

use App\Models\InstagramPost;
use App\Models\NewsItem;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\DemoMetricsSeeder;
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

    foreach (['Cover title', 'Opening text', 'Point title', 'Explanation', 'Closing text'] as $label) {
        expect($file)->toContain("label: '{$label}'");
    }

    expect($file)->toContain('minPercent: 1')
        ->and($file)->toContain('maxPercent: 200');
});

test('reference posts come from the server, not a sample catalogue', function () {
    // The client catalogue is gone: posts are scraped per province and shipped as a page prop.
    expect(file_exists(resource_path('js/configs/instagram-posts.ts')))->toBeFalse();

    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('instagramPosts: InstagramPost[]')
        ->and($page)->not->toContain('/mock/');
});

test('the seed leaves both reference lists empty', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class, DemoContentSeeder::class, DemoMetricsSeeder::class]);

    // References come from the providers — news:refresh and instagram-posts:refresh — so the sample
    // data must not stand in for them. An empty picker is the honest starting point.
    expect(NewsItem::query()->count())->toBe(0)
        ->and(InstagramPost::query()->count())->toBe(0);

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
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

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

test('the reels template canvas is nine by sixteen and has one slide', function () {
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($slide)->toContain("aspect === '9/16'")
        ->and($wizard)->toContain('Reels: { min: 1, max: 1 }')
        ->and($wizard)->toContain("format === 'Reels' ? 1");
});

test('a reel completes detail and validates its clip range', function () {
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($wizard)->toContain("draft.format === 'Reels' || draft.format === 'Single Image'")
        ->and($wizard)->toContain('videoClipValid')
        ->and($wizard)->toContain('VIDEO_MIN_SECONDS')
        ->and($wizard)->toContain('videoMaxSeconds');
});
