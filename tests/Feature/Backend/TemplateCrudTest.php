<?php

use App\Models\InstagramAccount;
use App\Models\Template;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function templateConfig(): array
{
    return [
        'frames' => ['cover' => null, 'content' => null, 'cta' => null],
        'colors' => ['accent' => '#22aa88', 'tag' => '#113322', 'ink' => '#ffffff', 'footer' => '#111111', 'scrim' => 'linear-gradient(to top, #000, transparent)', 'scrimOpacity' => 60],
        'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'left', 'paddingX' => 8, 'paddingY' => 12],
        'slots' => ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => false],
    ];
}

function makeTemplate(User $user): Template
{
    $template = new Template;
    $template->forceFill([
        'user_id' => $user->id,
        'slug' => 'custom-'.strtolower((string) Str::ulid()),
        'name' => 'My template',
        'description' => 'A test template',
        'content_type' => 'Carousel',
        'config' => templateConfig(),
    ])->save();

    return $template;
}

test('a user can create, update, and delete a custom template', function () {
    $user = User::factory()->create();

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'My template',
        'description' => 'A test template',
        'content_type' => 'Carousel',
        'config' => [...templateConfig(), 'html' => '<script>alert(1)</script><h1>{{headline}}</h1>', 'css' => 'body { color: red; }'],
    ])->assertCreated()->json('data');

    expect($created['id'])->toStartWith('custom-')
        ->and($created['layout'])->toBe('custom-overlay')
        ->and($created['customConfig']['colors']['accent'])->toBe('#22aa88')
        ->and($created['customConfig']['html'])->not->toContain('<script')
        ->and($created['customConfig']['css'])->toContain('.simedia-tpl-overlay body');

    $this->actingAs($user)->patchJson('/api/v1/templates/'.$created['id'], [
        'name' => 'Renamed template',
        'config' => templateConfig(),
    ])->assertOk()->assertJsonPath('data.name', 'Renamed template');

    $this->actingAs($user)->deleteJson('/api/v1/templates/'.$created['id'])->assertOk();

    expect(Template::query()->count())->toBe(0);
});

test('frame upload stores a same-origin png and rejects svg', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/api/v1/templates/frames', [
        'file' => UploadedFile::fake()->image('frame.png', 1080, 1080),
    ], ['Accept' => 'application/json'])->assertCreated();

    expect($response->json('data.url'))->toStartWith('/storage/media/templates/');
    $this->actingAs($user)->post('/api/v1/templates/frames', [
        'file' => UploadedFile::fake()->createWithContent('frame.svg', '<svg></svg>'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();
});

test('another user cannot update, delete, or select a template they do not own', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $template = makeTemplate($owner);
    $account = InstagramAccount::factory()->for($other)->create();

    $this->actingAs($other)->patchJson('/api/v1/templates/'.$template->slug, ['name' => 'Mine'])->assertNotFound();
    $this->actingAs($other)->deleteJson('/api/v1/templates/'.$template->slug)->assertNotFound();

    $this->actingAs($other)->patchJson("/api/v1/instagram-accounts/{$account->id}/setup", [
        'location' => Provinces::names()[0],
        'template_id' => $template->slug,
    ])->assertUnprocessable();
});

test('a template used by a connected account cannot be deleted', function () {
    $user = User::factory()->create();
    $template = makeTemplate($user);
    InstagramAccount::factory()->for($user)->create([
        'username' => 'narvianews',
        'template_id' => $template->slug,
        'status' => 'connected',
        'superseded_at' => null,
    ]);

    $response = $this->actingAs($user)->deleteJson('/api/v1/templates/'.$template->slug)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('template');

    expect((string) $response->json('errors.template.0'))->toContain('@narvianews');
});

test('deleting a template clears template_id on disconnected accounts', function () {
    $user = User::factory()->create();
    $template = makeTemplate($user);
    $disconnected = InstagramAccount::factory()->for($user)->create([
        'username' => 'old_account',
        'template_id' => $template->slug,
        'status' => 'disconnected',
        'superseded_at' => null,
    ]);

    $this->actingAs($user)->deleteJson('/api/v1/templates/'.$template->slug)->assertOk();

    expect($disconnected->refresh()->template_id)->toBeNull();
});

test('slot offsets are persisted and clamped by validation', function () {
    $user = User::factory()->create();
    $config = templateConfig();
    $config['slotOffsets'] = ['category' => ['x' => 12.5, 'y' => -170], 'headline' => ['x' => 0, 'y' => 5]];

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Positioned template',
        'config' => $config,
    ])->assertCreated()->json('data');

    expect($created['customConfig']['slotOffsets']['category'])->toBe(['x' => 12.5, 'y' => -170]);

    $config['slotOffsets']['category']['y'] = -201;

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Outside',
        'config' => $config,
    ])->assertUnprocessable()->assertJsonValidationErrors('config.slotOffsets.category.y');
});

test('slot style colors are validated and stored', function () {
    $user = User::factory()->create();
    $config = templateConfig();
    $config['slotStyles'] = [
        'headline' => ['color' => '#FACC15'],
        'card' => ['background' => '#1D3A8A'],
        'category' => ['color' => '#111111', 'background' => '#FACC15', 'fontSize' => 48],
    ];

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Colored template',
        'config' => $config,
    ])->assertCreated()->json('data');

    expect($created['customConfig']['slotStyles']['card']['background'])->toBe('#1D3A8A')
        ->and($created['customConfig']['slotStyles']['category']['fontSize'])->toBe(48);

    $config['slotStyles']['headline']['color'] = 'red; background:url(https://evil.test)';
    $config['slotStyles']['category']['fontSize'] = 121;

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Unsafe colors',
        'config' => $config,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['config.slotStyles.headline.color', 'config.slotStyles.category.fontSize']);
});

test('element sizes and offsets are stored for boxes, ornaments, and labels', function () {
    $user = User::factory()->create();
    $config = templateConfig();
    $config['slotOffsets'] = [
        'card' => ['x' => 0, 'y' => -12],
        'ornament-1' => ['x' => 4, 'y' => 2],
        'category' => ['x' => 1, 'y' => 3],
    ];
    $config['slotStyles'] = [
        'category' => ['width' => 28, 'height' => 8],
        'ornament-1' => ['scale' => 1.6],
    ];

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Resizable template',
        'config' => $config,
    ])->assertCreated()->json('data');

    expect($created['customConfig']['slotOffsets']['ornament-1'])->toBe(['x' => 4, 'y' => 2])
        ->and($created['customConfig']['slotStyles']['category']['width'])->toBe(28)
        ->and($created['customConfig']['slotStyles']['ornament-1']['scale'])->toBe(1.6);

    $config['slotStyles']['category']['width'] = 150;
    $config['slotStyles']['ornament-1']['scale'] = 10;

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Invalid sizes',
        'config' => $config,
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'config.slotStyles.category.width',
        'config.slotStyles.ornament-1.scale',
    ]);
});

test('per-role designs are validated, sanitized, and stored independently', function () {
    $user = User::factory()->create();
    $config = templateConfig();
    $config['designMode'] = 'per-role';
    $config['roles'] = [
        'cover' => [
            'html' => '<script>bad()</script><h1>{{headline}}</h1>',
            'css' => 'body { color: red; }',
            'slots' => ['headline' => true, 'opening' => false],
            'slotOffsets' => ['headline' => ['x' => 4, 'y' => 6]],
            'slotStyles' => ['headline' => ['fontSize' => 48, 'color' => '#FACC15']],
        ],
        'content' => [
            'html' => '<p>{{headline}}</p><p>{{opening}}</p>',
            'css' => '.copy { color: white; }',
            'slots' => ['headline' => true, 'opening' => true],
        ],
        'cta' => [
            'html' => '<h2>{{headline}}</h2><p>{{opening}}</p>',
            'css' => '.cta { color: yellow; }',
            'slots' => ['headline' => true, 'opening' => true, 'handle' => false],
        ],
    ];

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Per-role template',
        'config' => $config,
    ])->assertCreated()->json('data');

    expect($created['customConfig']['designMode'])->toBe('per-role')
        ->and($created['customConfig']['roles']['cover']['html'])->not->toContain('<script')
        ->and($created['customConfig']['roles']['cover']['css'])->toContain('.simedia-tpl-overlay body')
        ->and($created['customConfig']['roles']['cover']['slotOffsets']['headline'])->toBe(['x' => 4, 'y' => 6])
        ->and($created['customConfig']['roles']['content']['slots']['opening'])->toBeTrue()
        ->and($created['customConfig']['roles']['cta']['slots']['handle'])->toBeFalse();

    $config['roles']['content']['slotStyles'] = ['headline' => ['scale' => 20]];

    $this->actingAs($user)->patchJson('/api/v1/templates/'.$created['id'], [
        'name' => 'Per-role template',
        'config' => $config,
    ])->assertUnprocessable()->assertJsonValidationErrors('config.roles.content.slotStyles.headline.scale');
});
