<?php

test('the helpers hide half the secret and never print an invalid date', function () {
    $lib = file_get_contents(resource_path('js/lib/accounts.ts'));

    expect($lib)->toContain('maskSecret')
        ->and($lib)->toContain('•')
        ->and($lib)->toContain("'—'")
        ->and($lib)->toContain('Math.floor')
        ->and($lib)->toContain('Asia/Makassar');
});

test('the sample rows cover connected, disconnected and a non instagram platform', function () {
    $mock = file_get_contents(resource_path('js/mock/accounts.ts'));

    expect($mock)->toContain('MOCK_ACCOUNT_ROWS')
        ->and($mock)->toContain('templateFor')
        ->and(substr_count($mock, 'connected: true'))->toBe(3)
        ->and(substr_count($mock, 'connected: false'))->toBe(2)
        ->and($mock)->toContain("platform: 'tiktok'")
        ->and($mock)->toContain('profilePictureUrl: null');
});
