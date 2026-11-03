<?php

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\VersionSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('the enums speak the same wire vocabulary as the typescript union types', function () {
    expect(ContentStatus::Draft->value)->toBe('Draft')
        ->and(ContentStatus::Published->value)->toBe('Published')
        ->and(ContentAspect::Portrait->value)->toBe('4/5')
        ->and(ContentAspect::Square->value)->toBe('1/1')
        ->and(VersionSource::User->value)->toBe('User')
        ->and(VersionSource::Ai->value)->toBe('AI');
});

test('every table the frontend reads exists', function () {
    foreach (['contents', 'content_versions', 'content_targets', 'instagram_accounts', 'schedules', 'publication_attempts'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    expect(Schema::hasColumns('instagram_accounts', ['location', 'platform', 'template_id']))->toBeTrue();
    expect(Schema::hasColumns('contents', ['aspect', 'text_style', 'news_source', 'news_url', 'draft_ready_at']))->toBeTrue();
    expect(Schema::hasColumns('content_versions', ['supporting_text', 'cover_category', 'cover_handle', 'slide_headlines', 'slide_bodies', 'slide_media_urls', 'slide_framings']))->toBeTrue();
});
