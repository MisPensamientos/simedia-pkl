<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\ImageGeneration\ImagePromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @param  list<string>|null  $briefs
 */
function promptVersion(Content $content, int $slides, ?array $briefs = null): ContentVersion
{
    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'Harbour market',
        'caption' => 'A caption',
        'hashtags' => ['#harbour'],
        'supporting_text' => 'Opening',
        'cover_category' => 'MARKET',
        'slide_headlines' => array_fill(0, $slides, 'Judul slide'),
        'slide_bodies' => array_fill(0, $slides, 'Kesepakatan tarif ekspor disepakati hari ini di Jakarta'),
        'slide_visual_briefs' => $briefs,
        'slide_media_urls' => array_fill(0, $slides, ''),
        'user_edited' => true,
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();

    return $version;
}

function promptContent(User $user, int $slides = 3): Content
{
    $account = InstagramAccount::factory()->for($user)->create();

    $content = Content::factory()->for($user)->create([
        'title' => 'Kesepakatan tarif ekspor',
        'content_type' => ContentType::Carousel,
        'status' => ContentStatus::Draft,
        'news_source' => 'Kompas',
        'draft_ready_at' => now(),
    ]);

    promptVersion($content, $slides);

    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-carousel-newsroom',
    ]);

    return $content->refresh();
}

function buildPrompt(Content $content, int $index, ImageStyle $style = ImageStyle::Photo): string
{
    $version = $content->versions()->find($content->selected_version_id);

    return app(ImagePromptBuilder::class)->build($content, $version, $index, $style);
}

test('each role gets its own shot type so a carousel never repeats a framing', function () {
    $content = promptContent(User::factory()->create());

    expect(buildPrompt($content, 0))->toContain('[SCENE]'."\n".'Wide establishing shot.')
        ->and(buildPrompt($content, 1))->toContain('Close-up detail shot.')
        ->and(buildPrompt($content, 2))->toContain('Elevated wide shot.');
});

test('the prompt carries the indonesian locale and leaves copy space for the template', function () {
    $prompt = buildPrompt(promptContent(User::factory()->create()), 1);

    expect($prompt)->toContain('Indonesian setting')
        ->and($prompt)->toContain('Southeast Asian features')
        ->and($prompt)->toContain('bottom quarter visually calm')
        ->and($prompt)->toContain('[COMPOSITION]')
        ->and($prompt)->toContain('[NEGATIVE]')
        ->and($prompt)->toContain('The image must contain no text of any kind.');
});

test('the prompt stays inside the encoder budget', function () {
    $content = promptContent(User::factory()->create());

    foreach ([0, 1, 2] as $index) {
        expect(strlen(buildPrompt($content, $index)))->toBeLessThanOrEqual(1300);
    }
});

test('an english visual brief wins over the indonesian story copy', function () {
    $user = User::factory()->create();
    $content = promptContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_visual_briefs' => [
            'Stacked burlap sacks of coffee beans in an export warehouse at dawn.',
            'A steel container crane lifting crates over a busy harbour.',
            'A cargo ship crossing calm water under afternoon light.',
        ],
    ])->save();

    $prompt = buildPrompt($content, 1);

    expect($prompt)->toContain('A steel container crane lifting crates over a busy harbour.')
        ->and($prompt)->not->toContain('Kesepakatan tarif ekspor disepakati hari ini');
});

test('a brief keeps the story copy as the fallback when the field is absent', function () {
    $prompt = buildPrompt(promptContent(User::factory()->create()), 1);

    expect($prompt)->toContain('Kesepakatan tarif ekspor disepakati hari ini');
});

test('a shot type written into the brief is not doubled', function () {
    $user = User::factory()->create();
    $content = promptContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_visual_briefs' => [
            'A wide-angle shot of an export warehouse at dawn.',
            'Close-up shot of coffee beans spilling from a burlap sack.',
            'A cargo ship crossing calm water under afternoon light.',
        ],
    ])->save();

    $prompt = buildPrompt($content, 1);

    expect($prompt)->toContain('Close-up detail shot. Coffee beans spilling from a burlap sack.')
        ->and($prompt)->not->toContain('detail shot. Close-up shot');
});

test('the style profile reaches the provider instead of being replaced', function () {
    $content = promptContent(User::factory()->create());

    expect(buildPrompt($content, 1, ImageStyle::ThreeD))
        ->toContain('three-dimensional render')
        ->toContain('soft global illumination')
        ->toContain('matte surfaces');
});

test('provider directives in a scene never reach the model as text', function () {
    $user = User::factory()->create();
    $content = promptContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        1,
        ImageStyle::Photo,
        scene: 'A harbour crane --ar 16:9 --style raw',
    );

    expect($prompt)->not->toContain('--ar')
        ->and($prompt)->not->toContain('--style');
});
