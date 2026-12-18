<?php

use App\Http\Requests\Api\V1\StoreTemplateRequest;
use App\Models\Template;
use App\Models\User;
use App\Services\Templates\DefaultTemplateCatalog;
use App\Services\Templates\DefaultTemplateSeeder;
use App\Services\Templates\RegionalTemplateCatalog;
use Database\Seeders\BaseTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

test('the default catalogue has twenty-five sanitized overlay and layer templates', function () {
    $templates = app(DefaultTemplateCatalog::class)->all();
    $hasHeadline = static function (array $template): bool {
        $html = (string) ($template['config']['html'] ?? '');

        if (str_contains($html, 'data-slot="headline"')) {
            return true;
        }

        $layers = $template['config']['layers'] ?? [];

        return is_array($layers) && collect($layers)->contains(
            static fn (array $layer): bool => ($layer['type'] ?? null) === 'slot' && ($layer['slotKey'] ?? null) === 'headline'
        );
    };

    $hasValidStyle = static function (array $template): bool {
        $css = (string) ($template['config']['css'] ?? '');
        $layers = $template['config']['layers'] ?? [];

        if ($css !== '') {
            return str_contains($css, '.simedia-tpl-overlay');
        }

        return is_array($layers) && $layers !== [];
    };

    expect($templates)->toHaveCount(25)
        ->and(array_unique(array_column($templates, 'slug')))->toHaveCount(25)
        ->and(collect($templates)->every($hasHeadline))->toBeTrue()
        ->and(collect($templates)->every($hasValidStyle))->toBeTrue();
});

test('all sixteen regional base templates pass template validation rules and can be edited immediately', function () {
    $regional = app(RegionalTemplateCatalog::class)->all();
    $rules = (new StoreTemplateRequest)->rules();

    expect($regional)->toHaveCount(16);

    foreach ($regional as $entry) {
        $validator = Validator::make([
            'name' => $entry['name'],
            'description' => $entry['description'],
            'content_type' => $entry['content_type'],
            'config' => $entry['config'],
        ], $rules);

        expect($validator->fails())
            ->toBeFalse("Validation failed for {$entry['slug']}: ".json_encode($validator->errors()->toArray()))
            ->and($entry['config']['layers'] ?? [])->not->toBeEmpty();
    }

    $notebook = collect($regional)->firstWhere('slug', 'simedia-regional-sumut-notebook');

    expect($notebook)->not->toBeNull()
        ->and((string) ($notebook['config']['html'] ?? ''))->toContain('tpl-notebook-svg')
        ->and((string) ($notebook['config']['css'] ?? ''))->toContain('.simedia-tpl-overlay')
        ->and($notebook['config']['layers'] ?? [])->not->toBeEmpty();
});

test('first use seeds all defaults once and marks the user', function () {
    $user = User::factory()->create();
    $seeder = app(DefaultTemplateSeeder::class);

    $seeder->ensureSeededFor($user);

    expect(Template::query()->where('user_id', $user->id)->count())->toBe(25)
        ->and($user->refresh()->default_templates_seeded_at)->not->toBeNull();

    Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-pine')->delete();
    $seeder->ensureSeededFor($user->refresh());

    expect(Template::query()->where('user_id', $user->id)->count())->toBe(24);
});

test('base template seeder adds missing regional templates for already-seeded users without overwriting edits', function () {
    $user = User::factory()->create(['default_templates_seeded_at' => now()]);
    $seeder = app(DefaultTemplateSeeder::class);
    $seeder->restoreMissingFor($user);

    Template::query()
        ->where('user_id', $user->id)
        ->where('slug', 'like', 'simedia-regional-%')
        ->delete();

    Template::query()
        ->where('user_id', $user->id)
        ->where('slug', 'simedia-portal-pine')
        ->update(['name' => 'Custom Pine']);

    (new BaseTemplateSeeder)->run();

    expect(Template::query()->where('user_id', $user->id)->count())->toBe(25)
        ->and(Template::query()->where('user_id', $user->id)->where('slug', 'simedia-regional-kabar-editorial')->exists())->toBeTrue()
        ->and(Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-pine')->value('name'))->toBe('Custom Pine');
});

test('restoring adds deleted defaults without overwriting edits', function () {
    $user = User::factory()->create();
    $seeder = app(DefaultTemplateSeeder::class);
    $seeder->ensureSeededFor($user);

    Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-ink')->delete();
    $kept = Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-pine')->firstOrFail();
    $kept->forceFill(['name' => 'My pine'])->save();

    expect($seeder->restoreMissingFor($user))->toBe(1)
        ->and(Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-pine')->value('name'))->toBe('My pine')
        ->and(Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-ink')->exists())->toBeTrue();
});

test('two users can own and edit the same default slug independently', function () {
    $seeder = app(DefaultTemplateSeeder::class);
    $first = User::factory()->create();
    $second = User::factory()->create();

    $seeder->ensureSeededFor($first);
    $seeder->ensureSeededFor($second);

    $first->templates()->where('slug', 'simedia-portal-pine')->update(['name' => 'First pine']);

    expect(Template::query()->where('user_id', $first->id)->where('slug', 'simedia-portal-pine')->value('name'))->toBe('First pine')
        ->and(Template::query()->where('user_id', $second->id)->where('slug', 'simedia-portal-pine')->value('name'))->toBe('Media Portal Clean — Pine');
});

test('the restore endpoint brings deleted defaults back for the owner', function () {
    $user = User::factory()->create();
    $seeder = app(DefaultTemplateSeeder::class);
    $seeder->ensureSeededFor($user);
    Template::query()->where('user_id', $user->id)->where('slug', 'simedia-single-mono')->delete();

    $this->actingAs($user)->postJson('/api/v1/templates/restore-defaults')
        ->assertOk()
        ->assertJsonPath('data.restored', 1);

    expect(Template::query()->where('user_id', $user->id)->where('slug', 'simedia-single-mono')->exists())->toBeTrue();
});

test('templates accept curated font families at template, layer, and slot levels and reject unknown fonts', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Custom Font Template',
        'content_type' => 'Single Image',
        'config' => [
            'designMode' => 'shared',
            'fontFamily' => 'plus-jakarta-sans',
            'slotStyles' => [
                'headline' => ['fontFamily' => 'playfair-display', 'color' => '#FFFFFF'],
            ],
            'layers' => [
                [
                    'id' => 'headline-1',
                    'type' => 'slot',
                    'name' => 'Headline',
                    'visible' => true,
                    'locked' => false,
                    'x' => 8,
                    'y' => 70,
                    'width' => 84,
                    'height' => null,
                    'slotKey' => 'headline',
                    'fontFamily' => 'oswald',
                    'fontSize' => 42,
                    'fontWeight' => 700,
                    'color' => '#FFFFFF',
                ],
            ],
        ],
    ])->assertCreated();

    $response
        ->assertJsonPath('data.customConfig.fontFamily', 'plus-jakarta-sans')
        ->assertJsonPath('data.customConfig.layers.0.fontFamily', 'oswald')
        ->assertJsonPath('data.customConfig.slotStyles.headline.fontFamily', 'playfair-display');

    $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Invalid Font Template',
        'content_type' => 'Single Image',
        'config' => [
            'designMode' => 'shared',
            'fontFamily' => 'malicious-font; background:url(https://evil.test)',
            'layers' => [],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['config.fontFamily']);
});
