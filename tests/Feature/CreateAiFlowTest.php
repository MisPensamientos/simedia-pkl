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
    $pipeline = file_get_contents(resource_path('js/lib/content-generation.ts'));

    // Scoped to the pipeline function: the media tab draws a slide with the same endpoint, and its
    // call sits earlier in the file.
    $body = substr($pipeline, (int) strpos($pipeline, 'export const generateContent'));
    $generate = strpos($body, '/generations`');
    $select = strpos($body, '/selected-version');
    $batch = strpos($body, '/image-generations/batches');

    expect($hook)->toContain("'/api/v1/contents'")
        ->and($hook)->toContain('generateContent({ contentId, versionId, slides, seedMedia, style: imageStyle ?? undefined })')
        ->and($generate)->not->toBeFalse()
        ->and($select)->not->toBeFalse()
        ->and($batch)->not->toBeFalse()
        // Order matters: a batch has to write into the version the content already shows.
        ->and($generate)->toBeLessThan($select)
        ->and($select)->toBeLessThan($batch);
});

test('a seeded reference always uses the selected target account name', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($flow)->toContain('accountName: account?.handle ?? seed.accountName')
        ->and($flow)->toContain('{ ...wizardSeed, accountName: account.handle, imageStyle: wizardStyle }');
});

test('the wizard receives hashtags as the one string the pipeline already built', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $pipeline = file_get_contents(resource_path('js/lib/content-generation.ts'));

    // The pipeline flattens the server's array exactly once. A second join in CreateFlow ran on a
    // string and threw `join is not a function`, failing the whole generation callback after the
    // draft had already been saved.
    expect($pipeline)->toContain("hashtags: output.hashtags.join(' ')")
        ->and($flow)->toContain('hashtags: ai.hashtags ?? seed.hashtags')
        ->and($flow)->not->toContain('(ai.hashtags ?? [])');
});

test('an Instagram Reels reference seeds a one-video draft and skips image generation', function () {
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($wizard)->toContain("post.type === 'Reels'")
        ->and($wizard)->toContain("kind: 'video'")
        ->and($wizard)->toContain("video ? 'Reels' : formatForMediaCount(media.length)")
        ->and($hook)->toContain("post?.type === 'Reels'")
        ->and($hook)->toContain("content_type: isReel && !reelCarousel ? 'Reels'")
        ->and($hook)->toContain("aspect: isReel && !reelCarousel ? '9/16'")
        ->and($picker)->toContain("post.type === 'Reels' ? 'Reels · '");
});

test('a Reels reference with more than one slide keeps the video as slide one and draws the rest', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($hook)->toContain('reelCarousel')
        ->and($hook)->toContain('slide_media_urls: isCarousel')
        ->and(file_get_contents(resource_path('js/lib/content-generation.ts')))->toContain('imageError')
        ->and($hook)->toContain('slide_covers: isReel && cover !== null')
        ->and($hook)->toContain("isReel && !reelCarousel ? 'Reels' : isCarousel ? 'Carousel'")
        ->and($flow)->toContain("seed.media?.[0]?.kind === 'video'")
        ->and($flow)->toContain('mediaFromGenerated((ai.mediaUrls ?? []).slice(1))')
        ->and($flow)->toContain('formatForMediaCount(media.length)');
});

test('a carousel seed carries one slide per requested slide, so the draft is valid', function () {
    $hook = file_get_contents(resource_path('js/lib/use-ai-generation.ts'));

    // A carousel with no slide bodies is rejected by StoreContentRequest before the model is asked.
    expect($hook)->toContain('Array.from({ length: slides }')
        ->and($hook)->toContain('slide_bodies')
        ->and($hook)->toContain('slide_headlines');
});

test('the batch is polled until every image settled, not once', function () {
    $pipeline = file_get_contents(resource_path('js/lib/content-generation.ts'));

    // Only these three states end the wait; `pending`, `processing` and `waiting` keep it going.
    expect($pipeline)->toContain("batch.status !== 'completed'")
        ->and($pipeline)->toContain("batch.status !== 'partial'")
        ->and($pipeline)->toContain("batch.status !== 'failed'")
        ->and($pipeline)->toContain('item.slide_index')
        ->and($pipeline)->toContain('mediaUrls[item.slide_index] = item.url');
});

test('a generation that never leaves pending fails instead of spinning forever', function () {
    $pipeline = file_get_contents(resource_path('js/lib/content-generation.ts'));

    // With no queue worker running, the row stays `pending` and no endpoint ever changes it. The
    // dialog used to sit on "writing the draft" indefinitely, which reads as slow rather than broken.
    expect($pipeline)->toContain('GENERATION_WAIT_MS')
        ->and($pipeline)->toContain('Date.now()')
        ->and($pipeline)->toContain('The generation did not start')
        // The wait has to be a real ceiling, not a counter that a fast poll could exhaust.
        ->and($pipeline)->toContain('deadline');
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
