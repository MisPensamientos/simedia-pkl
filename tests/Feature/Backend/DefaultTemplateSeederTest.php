<?php

use App\Models\Template;
use App\Models\User;
use App\Services\Templates\DefaultTemplateCatalog;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the default catalogue has nine sanitized overlay templates', function () {
    $templates = app(DefaultTemplateCatalog::class)->all();

    expect($templates)->toHaveCount(9)
        ->and(array_unique(array_column($templates, 'slug')))->toHaveCount(9)
        ->and(collect($templates)->every(fn (array $template): bool => str_contains($template['config']['html'], 'data-slot="headline"')))->toBeTrue()
        ->and(collect($templates)->every(fn (array $template): bool => str_contains($template['config']['css'], '.simedia-tpl-overlay')))->toBeTrue();
});

test('first use seeds all defaults once and marks the user', function () {
    $user = User::factory()->create();
    $seeder = app(DefaultTemplateSeeder::class);

    $seeder->ensureSeededFor($user);

    expect(Template::query()->where('user_id', $user->id)->count())->toBe(9)
        ->and($user->refresh()->default_templates_seeded_at)->not->toBeNull();

    Template::query()->where('user_id', $user->id)->where('slug', 'simedia-portal-pine')->delete();
    $seeder->ensureSeededFor($user->refresh());

    expect(Template::query()->where('user_id', $user->id)->count())->toBe(8);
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
