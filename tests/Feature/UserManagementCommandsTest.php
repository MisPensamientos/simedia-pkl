<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('users:update changes name, email, and password while preserving composio_user_id', function () {
    $user = User::factory()->create([
        'name' => 'Demo simedia',
        'email' => 'demo@simedia.test',
        'password' => 'password',
    ]);
    $originalComposioId = $user->composio_user_id;

    $this->artisan('users:update', [
        'email' => 'demo@simedia.test',
        '--name' => 'Redaksi Utama',
        '--email' => 'Redaksi@Simedia.ID',
        '--password' => 'NewSecret123!',
    ])->assertSuccessful();

    $user->refresh();

    expect($user->name)->toBe('Redaksi Utama')
        ->and($user->email)->toBe('redaksi@simedia.id')
        ->and($user->composio_user_id)->toBe($originalComposioId)
        ->and(Hash::check('NewSecret123!', $user->password))->toBeTrue();
});

test('users:update rejects missing user, duplicate email, and short password', function () {
    $first = User::factory()->create(['email' => 'first@simedia.id']);
    User::factory()->create(['email' => 'second@simedia.id']);

    $this->artisan('users:update', [
        'email' => 'nobody@simedia.id',
        '--name' => 'Ghost',
    ])->assertFailed();

    $this->artisan('users:update', [
        'email' => $first->email,
        '--email' => 'second@simedia.id',
    ])->assertFailed();

    $this->artisan('users:update', [
        'email' => $first->email,
        '--password' => '1234',
    ])->assertFailed();
});

test('users:delete requires confirmation unless --force is passed', function () {
    $user = User::factory()->create(['email' => 'demo@simedia.test']);

    $this->artisan('users:delete', ['email' => 'demo@simedia.test'])
        ->expectsConfirmation(
            "Permanently delete {$user->email} (id: {$user->id}) and its related workspace data?",
            'no',
        )
        ->assertSuccessful();

    expect(User::find($user->id))->not->toBeNull();

    $this->artisan('users:delete', ['email' => 'demo@simedia.test', '--force' => true])
        ->assertSuccessful();

    expect(User::find($user->id))->toBeNull();
});

test('users:delete fails when the email does not exist', function () {
    $this->artisan('users:delete', ['email' => 'missing@simedia.test', '--force' => true])
        ->assertFailed();
});

test('users:list prints all operator accounts in a table', function () {
    $user = User::factory()->create([
        'name' => 'Administrator',
        'username' => 'admin',
        'email' => 'admin@simedia.web.id',
    ]);

    $this->artisan('users:list')
        ->expectsTable(
            ['ID', 'Name', 'Username', 'Email', 'Created At'],
            [[$user->id, 'Administrator', 'admin', 'admin@simedia.web.id', $user->created_at?->toDateTimeString() ?? '-']],
        )
        ->assertSuccessful();
});
