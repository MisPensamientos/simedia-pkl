<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('nav config lists the five english destinations', function () {
    $file = file_get_contents(resource_path('js/configs/navConfig.ts'));

    foreach (['Dashboard', 'Content', 'Create', 'Accounts', 'Analytics'] as $label) {
        expect($file)->toContain("label: '{$label}'");
    }

    expect($file)->not->toContain("label: 'Publication'");
});

test('nav config has no indonesian labels', function () {
    $file = file_get_contents(resource_path('js/configs/navConfig.ts'));

    foreach (['Dasbor', 'Konten', 'Akun', 'Publikasi', 'Kinerja', 'Buat'] as $label) {
        expect($file)->not->toContain("label: '{$label}'");
    }
});

test('platform config marks five read only platforms', function () {
    $file = file_get_contents(resource_path('js/configs/platforms.ts'));

    foreach (['Instagram', 'TikTok', 'X', 'Threads', 'Facebook', 'YouTube'] as $label) {
        expect($file)->toContain("label: '{$label}'");
    }

    expect(substr_count($file, 'readOnly: true'))->toBe(5);
});

test('shell renders for a signed in user', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/home')
        ->assertOk()
        ->assertSee('data-page', false);
});
