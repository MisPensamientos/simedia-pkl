<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function sampleManualLayers(): array
{
    return [
        [
            'id' => 'layer-scrim-1',
            'type' => 'scrim',
            'name' => 'Bottom Gradient',
            'visible' => true,
            'locked' => false,
            'x' => 0,
            'y' => 0,
            'width' => 100,
            'height' => 125,
            'opacity' => 85,
            'scrimDirection' => 'bottom',
            'scrimColor' => '#000000',
            'scrimCoverage' => 75,
        ],
        [
            'id' => 'layer-logo-1',
            'type' => 'logo',
            'name' => 'Brand Logo',
            'visible' => true,
            'locked' => false,
            'x' => 6,
            'y' => 6,
            'width' => 18,
            'height' => 9,
            'rotation' => 0,
            'opacity' => 100,
            'src' => '/storage/media/templates/assets/01testlogo.png',
            'objectFit' => 'contain',
            'lockAspectRatio' => true,
            'naturalWidth' => 400,
            'naturalHeight' => 200,
            'borderRadius' => 8,
            'paddingX' => 0,
            'paddingY' => 0,
        ],
        [
            'id' => 'layer-headline-1',
            'type' => 'slot',
            'name' => 'Headline',
            'visible' => true,
            'locked' => false,
            'x' => 7,
            'y' => 72,
            'width' => 86,
            'height' => null,
            'opacity' => 100,
            'slotKey' => 'headline',
            'hideIfEmpty' => false,
            'fontSize' => 62,
            'fontWeight' => 800,
            'textAlign' => 'left',
            'lineHeight' => 1.1,
            'letterSpacing' => -0.02,
            'uppercase' => false,
            'color' => '#FFFFFF',
            'background' => 'transparent',
        ],
        [
            'id' => 'layer-cta-1',
            'type' => 'text',
            'name' => 'Swipe CTA',
            'visible' => true,
            'locked' => false,
            'x' => 7,
            'y' => 110,
            'width' => 30,
            'height' => null,
            'opacity' => 100,
            'text' => 'GESER →',
            'fontSize' => 22,
            'fontWeight' => 700,
            'textAlign' => 'center',
            'color' => '#FFFFFF',
            'background' => '#10B981',
            'borderRadius' => 999,
            'paddingX' => 2.5,
            'paddingY' => 1.2,
        ],
        [
            'id' => 'layer-shape-1',
            'type' => 'shape',
            'name' => 'Accent Bar',
            'visible' => true,
            'locked' => false,
            'x' => 7,
            'y' => 68,
            'width' => 16,
            'height' => 1.2,
            'opacity' => 100,
            'shapeKind' => 'rectangle',
            'background' => '#10B981',
            'borderRadius' => 999,
        ],
    ];
}

test('a user can upload a png, webp, or jpg template logo asset with dimensions', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/api/v1/templates/assets', [
        'file' => UploadedFile::fake()->image('brand-logo.png', 640, 320),
    ], ['Accept' => 'application/json'])->assertCreated();

    $data = $response->json('data');

    expect($data['url'])->toStartWith('/storage/media/templates/assets/')
        ->and($data['path'])->toStartWith('media/templates/assets/')
        ->and($data['width'])->toBe(640)
        ->and($data['height'])->toBe(320);

    Storage::disk('public')->assertExists($data['path']);

    $this->actingAs($user)->post('/api/v1/templates/assets', [
        'file' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();
});

test('a manual template with dynamic layers and logo can be created and updated', function () {
    $user = User::factory()->create();
    $layers = sampleManualLayers();

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Manual Editorial Brand',
        'description' => 'Built visually with dynamic layers and logo',
        'content_type' => 'Carousel',
        'config' => [
            'designMode' => 'shared',
            'layers' => $layers,
            'slots' => ['category' => false, 'headline' => true, 'opening' => false, 'handle' => false, 'source' => false],
        ],
    ])->assertCreated()->json('data');

    expect($created['name'])->toBe('Manual Editorial Brand')
        ->and($created['customConfig']['layers'])->toHaveCount(5)
        ->and($created['customConfig']['layers'][1]['type'])->toBe('logo')
        ->and($created['customConfig']['layers'][1]['src'])->toBe('/storage/media/templates/assets/01testlogo.png')
        ->and($created['customConfig']['layers'][2]['slotKey'])->toBe('headline');

    $updatedLayers = array_slice($layers, 0, 3);

    $updated = $this->actingAs($user)->patchJson('/api/v1/templates/'.$created['id'], [
        'name' => 'Manual Editorial Brand v2',
        'config' => [
            'designMode' => 'shared',
            'layers' => $updatedLayers,
            'slots' => ['category' => false, 'headline' => true, 'opening' => false, 'handle' => false, 'source' => false],
        ],
    ])->assertOk()->json('data');

    expect($updated['name'])->toBe('Manual Editorial Brand v2')
        ->and($updated['customConfig']['layers'])->toHaveCount(3);
});

test('hybrid template keeps existing html overlay while storing logo layers per role', function () {
    $user = User::factory()->create();
    $logoLayer = sampleManualLayers()[1];

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Hybrid Logo Template',
        'config' => [
            'designMode' => 'per-role',
            'roles' => [
                'cover' => [
                    'html' => '<div class="tpl-root"><p data-slot="headline">{{headline}}</p></div>',
                    'css' => '.tpl-root { color: #ffffff; }',
                    'layers' => [$logoLayer],
                ],
                'content' => [
                    'html' => '<div class="tpl-root"><p data-slot="headline">{{headline}}</p></div>',
                    'css' => '.tpl-root { color: #ffffff; }',
                    'layers' => [],
                ],
            ],
        ],
    ])->assertCreated()->json('data');

    expect($created['customConfig']['roles']['cover']['html'])->toContain('{{headline}}')
        ->and($created['customConfig']['roles']['cover']['layers'])->toHaveCount(1)
        ->and($created['customConfig']['roles']['cover']['layers'][0]['src'])->toBe('/storage/media/templates/assets/01testlogo.png');
});

test('template layer validation rejects external logo urls and invalid layer types', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Unsafe Logo',
        'config' => [
            'layers' => [
                [
                    'id' => 'layer-bad-logo',
                    'type' => 'logo',
                    'name' => 'External Logo',
                    'visible' => true,
                    'locked' => false,
                    'x' => 5,
                    'y' => 5,
                    'width' => 20,
                    'height' => 20,
                    'src' => 'https://evil.example/logo.png',
                ],
            ],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('config.layers.0.src');

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Unknown Layer Type',
        'config' => [
            'layers' => [
                [
                    'id' => 'layer-bad-type',
                    'type' => 'script',
                    'name' => 'Bad',
                    'visible' => true,
                    'locked' => false,
                    'x' => 0,
                    'y' => 0,
                    'width' => 10,
                    'height' => 10,
                ],
            ],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('config.layers.0.type');

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Missing Logo Src',
        'config' => [
            'layers' => [
                [
                    'id' => 'layer-logo-ai',
                    'type' => 'logo',
                    'name' => 'Brand logo',
                    'visible' => true,
                    'locked' => false,
                    'x' => 76,
                    'y' => 6,
                    'width' => 18,
                    'height' => 18,
                    'src' => '',
                ],
            ],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('config.layers.0.src');
});
