<?php

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Http\Resources\Api\V1\ContentResource;
use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Serialise the way the API does. Calling `toArray()` directly leaves nested resources as objects,
 * which would assert on an internal shape rather than the JSON a page actually receives.
 *
 * @return array<string, mixed>
 */
$wire = fn (ContentResource $resource): array => json_decode((string) json_encode($resource), true);

test('the content resource speaks the field names the typescript type declares', function () use ($wire) {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create([
        'title' => 'Harbour market',
        'content_type' => ContentType::Carousel,
        'aspect' => ContentAspect::Portrait,
        'status' => ContentStatus::Draft,
    ]);

    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'The market at first light',
        'caption' => 'A caption',
        'hashtags' => ['#sample'],
        'user_edited' => true,
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();

    $payload = $wire(ContentResource::make($content->load(['versions', 'targets'])));

    expect($payload)->toHaveKeys([
        'id', 'owner_id', 'title', 'content_type', 'aspect', 'status', 'media_url',
        'news_source', 'news_url', 'text_style', 'image_style', 'draft_ready',
        'selected_version_id', 'versions', 'targets', 'created_at', 'updated_at',
    ])
        ->and($payload['content_type'])->toBe('Carousel')
        ->and($payload['aspect'])->toBe('4/5')
        ->and($payload['status'])->toBe('Draft')
        ->and($payload['id'])->toBeInt()
        ->and($payload['versions'][0]['source'])->toBe('User')
        ->and($payload['versions'][0]['headline'])->toBe('The market at first light');
});

test('a version omits the text elements it does not carry', function () use ($wire) {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $version = $content->versions()->create([
        'label' => 'Versi User #1', 'source' => VersionSource::User,
        'headline' => 'h', 'caption' => 'c', 'hashtags' => [], 'user_edited' => true,
    ]);
    $content->forceFill(['selected_version_id' => $version->id])->save();

    $payload = $wire(ContentResource::make($content->load(['versions'])));

    expect($payload['versions'][0])->not->toHaveKey('supporting_text')
        ->and($payload['versions'][0])->not->toHaveKey('slide_headlines');
});

test('a version emits the elements it does carry', function () use ($wire) {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $version = $content->versions()->create([
        'label' => 'Versi User #1', 'source' => VersionSource::User,
        'headline' => 'h', 'caption' => 'c', 'hashtags' => [], 'user_edited' => true,
        'supporting_text' => 'opening',
        'slide_headlines' => ['one', 'two', 'three'],
        'slide_framings' => [['fit' => 'cover', 'x' => 50, 'y' => 50, 'zoom' => 1]],
    ]);
    $content->forceFill(['selected_version_id' => $version->id])->save();

    $payload = $wire(ContentResource::make($content->load(['versions'])));

    expect($payload['versions'][0]['supporting_text'])->toBe('opening')
        ->and($payload['versions'][0]['slide_headlines'])->toBe(['one', 'two', 'three']);
});
