<?php

use App\Enums\ContentType;
use App\Jobs\GenerateContentBatchJob;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.model' => 'test-model',
        'services.ninerouter.base_url' => 'https://google-ai.test/v1',
        'services.ninerouter.batch_pace_ms' => 0,
    ]);
});

function uploadBatchAiPayload(array $payload): array
{
    return [
        'choices' => [[
            'message' => [
                'content' => json_encode($payload),
            ],
        ]],
    ];
}

test('uploading a photo for multiple accounts generates varied copy with anti-duplicate prompts and keeps raw media', function () {
    Queue::fake();

    $promptsSent = [];

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => function ($request) use (&$promptsSent) {
            $body = $request->data();
            $userMsg = (string) ($body['messages'][1]['content'] ?? '');
            $promptsSent[] = $userMsg;
            $index = count($promptsSent);

            return Http::response(uploadBatchAiPayload([
                'headline' => "Opening cabang baru versi akun {$index}",
                'supporting_text' => "Pembuka unik untuk audiens akun {$index}.",
                'cover_category' => 'BISNIS',
                'caption' => "Paragraf pembuka unik ke-{$index} untuk grand opening cabang Banjarmasin.",
                'hashtags' => ["#CabangBaru{$index}", '#Banjarmasin'],
            ]));
        },
    ]);

    $user = User::factory()->create();
    $accounts = collect([1, 2, 3])->map(fn (int $i) => InstagramAccount::factory()->for($user)->create([
        'username' => "media_region_{$i}",
        'location' => "Provinsi {$i}",
        'status' => InstagramAccount::STATUS_CONNECTED,
        'template_id' => 'simedia-carousel-instadeck',
    ]))->all();

    $photoUrl = 'https://media.example.test/storage/media/uploaded-photo.jpg';

    $response = $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'upload',
        'format' => 'Single Image',
        'uploaded_media' => [
            ['url' => $photoUrl, 'kind' => 'image', 'cover_url' => null],
        ],
        'apply_template' => false,
        'auto_publish_mode' => 'publish',
        'assignments' => collect($accounts)->map(fn (InstagramAccount $account) => [
            'account_id' => $account->id,
            'reference_label' => 'Grand opening Banjarmasin',
            'reference_summary' => 'Cabang baru resmi dibuka di Banjarmasin pukul 10.00 WITA dengan promo diskon 30 persen.',
            'reference_image' => $photoUrl,
        ])->all(),
    ])->assertCreated()
        ->assertJsonPath('data.reference_type', 'upload')
        ->assertJsonPath('data.apply_template', false)
        ->assertJsonPath('data.auto_publish_mode', 'publish')
        ->assertJsonPath('data.total', 3);

    Queue::assertPushed(GenerateContentBatchJob::class);

    $batch = ContentBatch::query()->findOrFail($response->json('data.id'));
    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $contents = Content::query()
        ->where('batch_id', $batch->id)
        ->with(['versions', 'targets'])
        ->orderBy('id')
        ->get();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($contents)->toHaveCount(3)
        ->and($promptsSent)->toHaveCount(3)
        // Account #2 prompt explicitly avoids account #1's headline & opening; account #3 avoids #1 & #2.
        ->and($promptsSent[0])->toContain('Variasi akun #1')
        ->and($promptsSent[1])->toContain('Variasi akun #2')
        ->and($promptsSent[1])->toContain('Opening cabang baru versi akun 1')
        ->and($promptsSent[2])->toContain('Opening cabang baru versi akun 2');

    foreach ($contents as $idx => $content) {
        $version = $content->versions->firstOrFail();
        $target = $content->targets->firstOrFail();

        expect($content->content_type)->toBe(ContentType::SingleImage)
            ->and($content->media_url)->toBe($photoUrl)
            ->and($version->headline)->toBe('Opening cabang baru versi akun '.($idx + 1))
            ->and($version->slide_media_urls)->toBe([$photoUrl])
            ->and($version->slide_media_types)->toBe(['image'])
            ->and($version->slide_template_enabled)->toBe([false])
            ->and($target->media_urls)->toBe([$photoUrl]);
    }
});

test('uploading a multi-slide carousel keeps all uploaded photos without calling image generation', function () {
    Queue::fake();
    config(['services.image_generation.enabled' => true]);

    $imageGenCalls = 0;

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(uploadBatchAiPayload([
            'headline' => 'Tiga momen pameran kuliner lokal',
            'supporting_text' => 'Ratusan pelaku UMKM memadati alun-alun kota.',
            'cover_category' => 'KULINER',
            'caption' => 'Pameran kuliner lokal digelar akhir pekan ini dengan ratusan tenant.',
            'hashtags' => ['#KulinerLokal', '#UMKM'],
            'slide_headlines' => [
                'Tiga momen pameran kuliner lokal',
                'Antrean stan makanan tradisional',
                'Catat jadwal akhir pekan ini',
            ],
            'slide_bodies' => [
                'Ratusan pelaku UMKM memadati alun-alun kota.',
                'Menu khas daerah terjual habis sebelum sore.',
                'Pengunjung bisa datang gratis sampai Minggu malam. Cek info lengkap lokasi dan jam buka di takarir.',
            ],
            'slide_visual_briefs' => ['Slide 1', 'Slide 2', 'Slide 3'],
        ])),
        'https://google-ai.test/v1/images/generations' => function () use (&$imageGenCalls) {
            $imageGenCalls++;

            return Http::response([], 200);
        },
    ]);

    $user = User::factory()->create();
    $accounts = collect([1, 2])->map(fn (int $i) => InstagramAccount::factory()->for($user)->create([
        'username' => "carousel_acct_{$i}",
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]))->all();

    $uploaded = [
        ['url' => 'https://media.example.test/storage/media/s1.jpg', 'kind' => 'image', 'cover_url' => null],
        ['url' => 'https://media.example.test/storage/media/s2.jpg', 'kind' => 'image', 'cover_url' => null],
        ['url' => 'https://media.example.test/storage/media/s3.jpg', 'kind' => 'image', 'cover_url' => null],
    ];

    $response = $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'upload',
        'format' => 'Carousel',
        'slide_count' => 3,
        'uploaded_media' => $uploaded,
        'apply_template' => true,
        'auto_publish_mode' => 'review',
        'assignments' => collect($accounts)->map(fn (InstagramAccount $account) => [
            'account_id' => $account->id,
            'reference_label' => 'Pameran kuliner lokal',
            'reference_summary' => 'Pameran kuliner UMKM berlangsung 3 hari di alun-alun.',
        ])->all(),
    ])->assertCreated();

    $batch = ContentBatch::query()->findOrFail($response->json('data.id'));
    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $contents = Content::query()->where('batch_id', $batch->id)->with(['versions', 'targets'])->get();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($imageGenCalls)->toBe(0)
        ->and($contents)->toHaveCount(2);

    foreach ($contents as $content) {
        $version = $content->versions->firstOrFail();

        expect($content->content_type)->toBe(ContentType::Carousel)
            ->and($version->slide_media_urls)->toBe([
                'https://media.example.test/storage/media/s1.jpg',
                'https://media.example.test/storage/media/s2.jpg',
                'https://media.example.test/storage/media/s3.jpg',
            ])
            ->and($version->slide_media_types)->toBe(['image', 'image', 'image'])
            ->and($version->slide_template_enabled)->toBe([true, true, true]);
    }
});

test('uploading a video creates Reels drafts with 9/16 aspect, cover metadata, and stagger settings', function () {
    Queue::fake();

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(uploadBatchAiPayload([
            'headline' => 'Detik-detik konser malam di stadion',
            'supporting_text' => 'Ribuan penonton menyalakan lampu ponsel bersamaan.',
            'cover_category' => 'HIBURAN',
            'caption' => 'Suasana konser malam berlangsung meriah sejak lagu pembuka.',
            'hashtags' => ['#KonserMalam', '#Reels'],
        ])),
    ]);

    $user = User::factory()->create();
    $accounts = collect([1, 2])->map(fn (int $i) => InstagramAccount::factory()->for($user)->create([
        'username' => "reels_acct_{$i}",
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]))->all();

    $videoUrl = 'https://media.example.test/storage/media/clip.mp4';
    $coverUrl = 'https://media.example.test/storage/media/clip-cover.jpg';

    $response = $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'upload',
        'format' => 'Reels',
        'uploaded_media' => [
            ['url' => $videoUrl, 'kind' => 'video', 'cover_url' => $coverUrl],
        ],
        'apply_template' => false,
        'auto_publish_mode' => 'stagger',
        'stagger_minutes' => 15,
        'assignments' => collect($accounts)->map(fn (InstagramAccount $account) => [
            'account_id' => $account->id,
            'reference_label' => 'Konser malam stadion',
            'reference_summary' => 'Video suasana konser malam di stadion kota.',
        ])->all(),
    ])->assertCreated()
        ->assertJsonPath('data.format', 'Reels')
        ->assertJsonPath('data.auto_publish_mode', 'stagger')
        ->assertJsonPath('data.stagger_minutes', 15);

    $batch = ContentBatch::query()->findOrFail($response->json('data.id'));
    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $contents = Content::query()->where('batch_id', $batch->id)->with(['versions', 'targets'])->get();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($contents)->toHaveCount(2);

    foreach ($contents as $content) {
        $version = $content->versions->firstOrFail();

        expect($content->content_type)->toBe(ContentType::Reels)
            ->and($content->aspect->value)->toBe('9/16')
            ->and($content->media_url)->toBe($videoUrl)
            ->and($version->slide_media_urls)->toBe([$videoUrl])
            ->and($version->slide_media_types)->toBe(['video'])
            ->and($version->slide_covers)->toBe([$coverUrl])
            ->and($version->slide_cover_selected)->toBe([true])
            ->and($version->slide_template_enabled)->toBe([false]);
    }
});

test('upload batch validation requires uploaded media and rejects unsafe urls', function () {
    Queue::fake();
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'upload',
        'format' => 'Single Image',
        'assignments' => [[
            'account_id' => $account->id,
            'reference_label' => 'Missing media',
        ]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['uploaded_media']);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'upload',
        'format' => 'Single Image',
        'uploaded_media' => [
            ['url' => 'javascript:alert(1)', 'kind' => 'image'],
        ],
        'assignments' => [[
            'account_id' => $account->id,
            'reference_label' => 'Bad url',
        ]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['uploaded_media.0.url']);
});

test('upload media multi-account UI flow is wired across mode dialog, upload step, setup, batch hook, and flow', function () {
    $mode = file_get_contents(resource_path('js/components/simedia/create/CreateModeDialog.tsx'));
    $uploadStep = file_get_contents(resource_path('js/components/simedia/create/CreateUploadStep.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $hook = file_get_contents(resource_path('js/hooks/use-batch-run.ts'));
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($mode)->toContain("value: 'upload'")
        ->and($mode)->toContain('Upload media + AI copy')
        ->and($uploadStep)->toContain('/api/v1/media')
        ->and($uploadStep)->toContain('captureVideoCover')
        ->and($uploadStep)->toContain('Auto-publish to all')
        ->and($uploadStep)->toContain('Auto-schedule staggered')
        ->and($uploadStep)->toContain('Apply account template overlay')
        ->and($setup)->toContain('<CreateUploadStep')
        ->and($hook)->toContain("reference_type: 'upload'")
        ->and($flow)->toContain('handleBatchCompleted');
});
