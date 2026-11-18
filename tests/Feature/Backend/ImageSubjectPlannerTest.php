<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\User;
use App\Services\ImageGeneration\ImageSubjectPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function subjectPlanContent(User $user, string $title, string $caption): array
{
    $content = Content::factory()->for($user)->create([
        'title' => $title,
        'content_type' => ContentType::Carousel,
        'status' => ContentStatus::Draft,
    ]);

    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => $title,
        'caption' => $caption,
        'hashtags' => [],
        'supporting_text' => $caption,
        'slide_headlines' => ['Cover', 'Body', 'Closing'],
        'slide_bodies' => ['', $caption, 'Closing'],
        'slide_media_urls' => ['', '', ''],
        'user_edited' => true,
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();

    return [$content->refresh(), $version];
}

test('a named official is classified as a public figure', function () {
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'has_public_figure' => true,
                    'subject_kind' => 'politician',
                    'subject_name' => 'Menteri Kesehatan',
                    'reason' => 'The story names a government official as the subject.',
                ])],
            ]],
        ]),
    ]);

    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
    ]);

    [$content, $version] = subjectPlanContent(User::factory()->create(), 'Menteri Kesehatan berbicara', 'Menteri Kesehatan mengumumkan kebijakan baru.');

    $plan = app(ImageSubjectPlanner::class)->plan($content, $version);

    expect($plan->hasPublicFigure)->toBeTrue()
        ->and($plan->subjectKind)->toBe('politician')
        ->and($plan->subjectName)->toBe('Menteri Kesehatan');
});

test('a weather story is not a public figure', function () {
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'has_public_figure' => false,
                    'subject_name' => null,
                    'reason' => 'The story is about rain and traffic.',
                ])],
            ]],
        ]),
    ]);

    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
    ]);

    [$content, $version] = subjectPlanContent(User::factory()->create(), 'Hujan deras mengguyur kota', 'Banjir menghambat lalu lintas.');

    $plan = app(ImageSubjectPlanner::class)->plan($content, $version);

    expect($plan->hasPublicFigure)->toBeFalse()
        ->and($plan->subjectName)->toBeNull();
});

test('a classifier failure falls back to no figure scene', function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
    ]);

    Http::fake(['river.test/*' => Http::response('', 500)]);

    [$content, $version] = subjectPlanContent(User::factory()->create(), 'Hujan deras mengguyur kota', 'Banjir menghambat lalu lintas.');

    $plan = app(ImageSubjectPlanner::class)->plan($content, $version);

    expect($plan->hasPublicFigure)->toBeFalse();
});
