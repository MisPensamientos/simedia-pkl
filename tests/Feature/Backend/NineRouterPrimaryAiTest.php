<?php

use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\AiGenerationStatus;
use App\Enums\ContentAspect;
use App\Enums\ContentType;
use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Jobs\GenerateContentTextJob;
use App\Models\Content;
use App\Models\ContentGeneration;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\Templates\TemplateDesignAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.ai.provider' => '9router',
        'services.ninerouter.api_key' => '9router-secret-key',
        'services.ninerouter.base_url' => 'https://9router.test/v1',
        'services.ninerouter.model' => 'deepseek-ai/DeepSeek-V4.1-Flash-1017',
        'services.ninerouter.vision_model' => null,
        'services.ninerouter.image_model' => 'cf/@cf/black-forest-labs/flux-1-schnell',
        'services.google_ai.api_key' => null,
    ]);
});

test('all text generation routes directly through 9router with deepseek-ai/DeepSeek-V4.1-Flash-1017', function () {
    Http::fake([
        'https://9router.test/v1/chat/completions' => function ($request) {
            expect($request->header('Authorization')[0] ?? null)->toBe('Bearer 9router-secret-key')
                ->and($request->data()['model'])->toBe('deepseek-ai/DeepSeek-V4.1-Flash-1017');

            return Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'headline' => 'Berita Utama Hari Ini',
                            'supporting_text' => 'Ringkasan pembuka berita.',
                            'cover_category' => 'NASIONAL',
                            'caption' => 'Caption lengkap berita.',
                            'hashtags' => ['#Berita', '#Nasional'],
                        ]),
                    ],
                ]],
            ]);
        },
    ]);

    $generator = app(GoogleAiTextGenerator::class);
    $output = $generator->generate(['topic' => 'ekonomi']);

    expect($generator->activeProvider())->toBe('9router')
        ->and($generator->activeModel())->toBe('deepseek-ai/DeepSeek-V4.1-Flash-1017')
        ->and($output['headline'])->toBe('Berita Utama Hari Ini');
});

test('GenerateContentTextJob records 9router provider and model without google_ai key', function () {
    Http::fake([
        'https://9router.test/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'headline' => 'Judul dari 9router',
                        'supporting_text' => 'Pembuka singkat.',
                        'cover_category' => 'NEWS',
                        'caption' => 'Caption lengkap untuk konten.',
                        'hashtags' => ['#Simedia'],
                    ]),
                ],
            ]],
        ]),
    ]);

    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create([
        'content_type' => ContentType::SingleImage,
        'title' => 'Berita Uji 9router',
    ]);
    $seedVersion = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'Berita Uji 9router',
        'caption' => 'Ringkasan awal.',
        'hashtags' => ['#Awal'],
        'user_edited' => true,
    ]);
    $content->forceFill(['selected_version_id' => $seedVersion->id])->save();
    $generation = new ContentGeneration;
    $generation->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'scope' => 'all',
        'status' => AiGenerationStatus::Pending,
        'input' => ['version_id' => $seedVersion->id],
    ])->save();

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($generation->refresh()->error)->toBeNull()
        ->and($generation->status)->toBe(AiGenerationStatus::Completed)
        ->and($generation->provider)->toBe('9router')
        ->and($generation->model)->toBe('deepseek-ai/DeepSeek-V4.1-Flash-1017');
});

test('TemplateDesignAnalyzer sends multimodal vision request to 9router with the same key and model', function () {
    Http::fake([
        'https://9router.test/v1/chat/completions' => function ($request) {
            expect($request->header('Authorization')[0] ?? null)->toBe('Bearer 9router-secret-key')
                ->and($request->data()['model'])->toBe('deepseek-ai/DeepSeek-V4.1-Flash-1017')
                ->and($request->data()['messages'][0]['content'][1]['type'] ?? null)->toBe('image_url');

            return Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'name' => 'Portal Clean',
                            'html' => '<div class="tpl-root"><div class="card"><span data-slot="category">{{category}}</span><h1 data-slot="headline">{{headline}}</h1><p data-slot="opening">{{opening}}</p><span data-slot="handle">{{handle}}</span><span data-slot="source">{{source}}</span></div></div>',
                            'css' => '.simedia-tpl-overlay .tpl-root{position:absolute;inset:0;background:transparent}.simedia-tpl-overlay .card{position:relative}',
                        ]),
                    ],
                ]],
            ]);
        },
    ]);

    $image = UploadedFile::fake()->image('ref.png', 400, 500);
    $result = app(TemplateDesignAnalyzer::class)->analyze($image);

    expect($result['name'])->toBe('Portal Clean')
        ->and($result['config']['html'])->toContain('{{headline}}');
});

function riverTestPngBytes(): string
{
    $image = imagecreatetruecolor(8, 8);
    imagefilledrectangle($image, 0, 0, 7, 7, imagecolorallocate($image, 20, 120, 200));

    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

test('CloudflareImageGenerator routes through 9router images/generations without direct Cloudflare credentials', function () {
    config([
        'services.ninerouter.image_model' => 'cf/@cf/black-forest-labs/flux-1-schnell',
        'services.image_generation.cloudflare.account_id' => null,
        'services.image_generation.cloudflare.api_token' => null,
    ]);

    Http::fake([
        'https://9router.test/v1/images/generations' => function ($request) {
            expect($request->header('Authorization')[0] ?? null)->toBe('Bearer 9router-secret-key')
                ->and($request->data()['model'])->toBe('cf/@cf/black-forest-labs/flux-1-schnell')
                ->and($request->data()['prompt'])->toContain('A harbour at dawn')
                ->and($request->data()['n'])->toBe(1)
                ->and($request->data()['output_format'])->toBe('png')
                ->and($request->data()['watermark'])->toBeFalse()
                ->and($request->data()['prompt_extend'])->toBeFalse();

            return Http::response([
                'data' => [[
                    'b64_json' => base64_encode(riverTestPngBytes()),
                ]],
            ], 200);
        },
    ]);

    $generator = app(CloudflareImageGenerator::class);

    expect($generator->isConfigured())->toBeTrue();

    $image = $generator->generate(new ImageGenerationInput(
        prompt: 'A harbour at dawn',
        aspect: ContentAspect::Portrait,
        style: ImageStyle::Photo,
    ));

    expect($image->provider)->toBe('9router')
        ->and($image->model)->toBe('cf/@cf/black-forest-labs/flux-1-schnell')
        ->and($image->mime)->toBe('image/png')
        ->and($image->width)->toBe(8)
        ->and($image->height)->toBe(8);
});

test('CloudflareImageGenerator downloads image from 9router url when b64_json is absent', function () {
    config([
        'services.ninerouter.image_model' => 'cf/@cf/black-forest-labs/flux-1-schnell',
        'services.image_generation.cloudflare.account_id' => null,
        'services.image_generation.cloudflare.api_token' => null,
    ]);

    Http::fake([
        'https://9router.test/v1/images/generations' => Http::response([
            'data' => [[
                'url' => 'https://cdn.9router.test/generated.png',
            ]],
        ], 200),
        'https://cdn.9router.test/generated.png' => Http::response(
            riverTestPngBytes(),
            200,
            ['Content-Type' => 'image/png'],
        ),
    ]);

    $image = app(CloudflareImageGenerator::class)->generate(new ImageGenerationInput(
        prompt: 'A busy traditional market in Jakarta',
        aspect: ContentAspect::Square,
        style: ImageStyle::Photo,
    ));

    expect($image->provider)->toBe('9router')
        ->and($image->width)->toBe(8)
        ->and($image->height)->toBe(8);
});
