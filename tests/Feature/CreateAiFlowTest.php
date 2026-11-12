<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The generated draft is one flow across three endpoints.
 *
 * The seed draft has to exist before the model can write into it, and the image batch writes into
 * the text version the operator picked — so the hook must create, generate, select, then draw. These
 * assertions are on the hook's source because the flow is browser code; the endpoints behind each
 * call are covered by their own feature tests.
 */
test('the ai flow seeds a draft, writes it, selects the version, then draws the slides', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    $create = strpos($hook, "'/api/v1/contents'");
    $generate = strpos($hook, '/generations`');
    $select = strpos($hook, '/selected-version');
    $batch = strpos($hook, '/image-generations/batches');

    expect($create)->not->toBeFalse()
        ->and($generate)->not->toBeFalse()
        ->and($select)->not->toBeFalse()
        ->and($batch)->not->toBeFalse()
        // Order matters: a batch has to write into the version the content already shows.
        ->and($create)->toBeLessThan($generate)
        ->and($generate)->toBeLessThan($select)
        ->and($select)->toBeLessThan($batch);
});

test('a carousel seed carries one slide per requested slide, so the draft is valid', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    // A carousel with no slide bodies is rejected by StoreContentRequest before the model is asked.
    expect($hook)->toContain('Array.from({ length: slides }')
        ->and($hook)->toContain('slide_bodies')
        ->and($hook)->toContain('slide_headlines');
});

test('the batch is polled until every image settled, not once', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    // Only these three states end the wait; `pending`, `processing` and `waiting` keep it going.
    expect($hook)->toContain("batch.status !== 'completed'")
        ->and($hook)->toContain("batch.status !== 'partial'")
        ->and($hook)->toContain("batch.status !== 'failed'")
        ->and($hook)->toContain('item.slide_index')
        ->and($hook)->toContain('mediaUrls[item.slide_index] = item.url');
});

test('a generation that never leaves pending fails instead of spinning forever', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    // With no queue worker running, the row stays `pending` and no endpoint ever changes it. The
    // dialog used to sit on "writing the draft" indefinitely, which reads as slow rather than broken.
    expect($hook)->toContain('GENERATION_WAIT_MS')
        ->and($hook)->toContain('Date.now()')
        ->and($hook)->toContain('The generation did not start')
        // The wait has to be a real ceiling, not a counter that a fast poll could exhaust.
        ->and($hook)->toContain('timedOut');
});

test('the create page maps the generated media onto the wizard draft', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('mediaUrls')
        ->and($page)->toContain('slidesFromSeed');
});

test('the seed draft never sends an empty caption', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    // An Instagram reference has no article summary, and the save endpoint requires a caption; an
    // empty one is turned into null by the request pipeline and rejected before the model is asked.
    expect($hook)->toContain('caption: article?.summary || post?.caption || title');
});

test('an instagram reference keeps the post cover and draws the rest', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));

    // The first picture of the chosen post becomes the cover; every later slide is drawn.
    expect($hook)->toContain('posts.find((entry) => String(entry.id) === chosen.id)')
        ->and($hook)->toContain('post?.image_urls[0]')
        ->and($page)->toContain('posts: instagramPosts')
        ->and($wizard)->toContain('post.preview_urls?.[0] ?? post.image_urls[0]');
});

test('an instagram reference names the draft after the post, not Untitled draft', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    expect($hook)->toContain('article?.title ?? post?.headline')
        ->and($hook)->toContain('article?.summary || post?.caption');
});
