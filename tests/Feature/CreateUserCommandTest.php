<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('users:create creates an operator user with hashed password, composio id, and default templates', function () {
    $this->artisan('users:create', [
        '--name' => 'Redaksi Utama',
        '--email' => 'Redaksi@Simedia.ID',
        '--password' => 'StrongPass123!',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'redaksi@simedia.id')->first();

    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Redaksi Utama')
        ->and($user->composio_user_id)->not->toBeEmpty()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->default_templates_seeded_at)->not->toBeNull()
        ->and(Hash::check('StrongPass123!', $user->password))->toBeTrue()
        ->and($user->templates()->count())->toBeGreaterThan(0);
});

test('users:create supports interactive prompts', function () {
    $this->artisan('users:create')
        ->expectsQuestion('Name', 'Operator Satu')
        ->expectsQuestion('Email', 'operator@simedia.id')
        ->expectsQuestion('Password (min 8 characters)', 'SecretPass99!')
        ->assertSuccessful();

    expect(User::query()->where('email', 'operator@simedia.id')->exists())->toBeTrue();
});

test('users:create rejects duplicate emails and short passwords', function () {
    User::factory()->create(['email' => 'taken@simedia.id']);

    $this->artisan('users:create', [
        '--name' => 'Duplicate',
        '--email' => 'taken@simedia.id',
        '--password' => 'StrongPass123!',
    ])->assertFailed();

    $this->artisan('users:create', [
        '--name' => 'Short Pass',
        '--email' => 'new@simedia.id',
        '--password' => '1234',
    ])->assertFailed();

    expect(User::query()->where('email', 'new@simedia.id')->exists())->toBeFalse();
});

test('database seeder does not create the demo account in production', function () {
    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        (new DatabaseSeeder)->run();
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }

    expect(User::query()->where('email', 'demo@simedia.test')->exists())->toBeFalse();
});
