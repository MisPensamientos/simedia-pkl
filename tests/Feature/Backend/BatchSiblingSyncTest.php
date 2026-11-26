<?php

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Events\BatchSiblingContentUpdated;
use App\Jobs\GenerateContentBatchJob;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

test('updating a batch draft with sync_batch_siblings syncs copy to same-source siblings without overwriting handles or templates', function () {
    $user = User::factory()->create();
    $accountA = InstagramAccount::factory()->for($user)->create([
        'username' => 'akun_a',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'template_id' => 'simedia-single-portal',
    ]);
    $accountB = InstagramAccount::factory()->for($user)->create([
        'username' => 'akun_b',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'template_id' => 'simedia-carousel-editorial',
    ]);
    $accountC = InstagramAccount::factory()->for($user)->create([
        'username' => 'akun_c',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'template_id' => 'simedia-single-portal',
    ]);

    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Berita Nasional',
        'reference_type' => 'national',
        'reference_label' => 'Berita Nasional',
        'reference_url' => 'https://news.example.test/sama',
        'format' => 'Single Image',
        'status' => 'completed',
        'total' => 3,
    ]);

    $makeDraft = function (InstagramAccount $account, string $url, ContentStatus $status = ContentStatus::Draft) use ($user, $batch): Content {
        $content = Content::factory()->for($user)->create([
            'batch_id' => $batch->id,
            'title' => 'Judul Awal',
            'content_type' => ContentType::SingleImage,
            'aspect' => ContentAspect::Portrait,
            'status' => $status,
            'news_url' => $url,
            'draft_ready_at' => now(),
        ]);
        $version = $content->versions()->create([
            'label' => 'Versi AI #1',
            'source' => VersionSource::Ai,
            'headline' => 'Headline Awal',
            'caption' => 'Caption Awal',
            'hashtags' => ['#Awal'],
            'cover_handle' => '@'.$account->username,
            'user_edited' => false,
        ]);
        $content->forceFill(['selected_version_id' => $version->id])->save();
        $content->targets()->create([
            'instagram_account_id' => $account->id,
            'template_id' => $account->template_id,
            'rendered_media_urls' => ['https://example.test/old.png'],
        ]);
        $batch->items()->create([
            'instagram_account_id' => $account->id,
            'content_id' => $content->id,
            'reference_label' => 'Berita Nasional',
            'reference_url' => $url,
            'status' => 'completed',
        ]);

        return $content;
    };

    $draftA = $makeDraft($accountA, 'https://news.example.test/sama');
    $draftB = $makeDraft($accountB, 'https://news.example.test/sama');
    $publishedC = $makeDraft($accountC, 'https://news.example.test/sama', ContentStatus::Published);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$draftA->id}", [
            'title' => 'Judul Baru Bersama',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Headline Baru Bersama',
            'caption' => 'Caption hasil revisi serentak.',
            'hashtags' => ['#Revisi'],
            'cover_handle' => 'akun_a',
            'sync_batch_siblings' => true,
        ])
        ->assertOk()
        ->assertJsonPath('meta.synced_siblings_count', 1);

    $draftB->refresh()->load(['selectedVersion', 'targets']);
    $publishedC->refresh()->load(['selectedVersion']);

    expect($draftB->title)->toBe('Judul Baru Bersama')
        ->and($draftB->selectedVersion->headline)->toBe('Headline Baru Bersama')
        ->and($draftB->selectedVersion->caption)->toBe('Caption hasil revisi serentak.')
        ->and($draftB->selectedVersion->cover_handle)->toBe('@akun_b')
        ->and($draftB->targets->first()->template_id)->toBe('simedia-carousel-editorial')
        ->and($draftB->targets->first()->rendered_media_urls)->toBe([])
        ->and($draftB->draft_ready_at)->toBeNull()
        ->and($publishedC->title)->toBe('Judul Awal');
});

test('batch custom_instructions are forwarded to GoogleAiTextGenerator for every item', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'username' => 'batch_instr',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'template_id' => 'simedia-single-portal',
    ]);

    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Topik Khusus',
        'reference_type' => 'national',
        'reference_label' => 'Topik Khusus',
        'reference_summary' => 'Ringkasan yang sudah diedit bersama.',
        'custom_instructions' => 'Gunakan nada kritis dan singkat.',
        'format' => 'Single Image',
        'slide_count' => 1,
        'status' => 'queued',
        'total' => 1,
    ]);
    $batch->items()->create([
        'instagram_account_id' => $account->id,
        'reference_label' => 'Topik Khusus',
        'reference_summary' => 'Ringkasan yang sudah diedit bersama.',
        'status' => 'queued',
    ]);

    $capturedContext = null;
    $generator = Mockery::mock(GoogleAiTextGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturnUsing(function (array $context) use (&$capturedContext): array {
        $capturedContext = $context;

        return [
            'headline' => 'Topik khusus dibahas singkat',
            'supporting_text' => 'Ringkasan singkat.',
            'cover_category' => 'NASIONAL',
            'caption' => 'Caption singkat.',
            'hashtags' => ['#Nasional'],
            'slide_headlines' => ['Topik khusus dibahas singkat'],
            'slide_bodies' => ['Ringkasan singkat.'],
        ];
    });

    (new GenerateContentBatchJob($batch->id))->handle($generator);

    expect($capturedContext['instructions'] ?? null)->toBe('Gunakan nada kritis dan singkat.')
        ->and($capturedContext['reference']['summary'] ?? null)->toBe('Ringkasan yang sudah diedit bersama.')
        ->and($batch->refresh()->status)->toBe('completed');
});

test('BatchSiblingContentUpdated event is dispatched when sync_batch_siblings is true', function () {
    Event::fake([BatchSiblingContentUpdated::class]);

    $user = User::factory()->create();
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Event Check',
        'reference_type' => 'national',
        'reference_label' => 'Event Check',
        'format' => 'Single Image',
        'status' => 'completed',
        'total' => 1,
    ]);
    $draft = Content::factory()->for($user)->create([
        'batch_id' => $batch->id,
        'status' => ContentStatus::Draft,
        'content_type' => ContentType::SingleImage,
        'aspect' => ContentAspect::Portrait,
    ]);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$draft->id}", [
            'title' => 'Updated',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Updated',
            'caption' => 'Updated caption',
            'hashtags' => [],
            'sync_batch_siblings' => true,
        ])
        ->assertOk();

    Event::assertDispatched(BatchSiblingContentUpdated::class);
});
