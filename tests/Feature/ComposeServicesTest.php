<?php

test('compose describes the postgres service the documents promise', function () {
    $yaml = file_get_contents(base_path('compose.yaml'));

    expect($yaml)->toContain('postgres:18.6')
        ->and($yaml)->toContain('simedia-postgres')
        ->and($yaml)->toContain('127.0.0.1:${SIMEDIA_DB_PORT:-5432}:5432')
        ->and($yaml)->toContain('pg_isready')
        ->and($yaml)->not->toContain('redis')
        ->and($yaml)->not->toContain('NARVIA');
});

test('compose credentials live in a gitignored example file', function () {
    $example = file_get_contents(base_path('compose.env.example'));
    $gitignore = file_get_contents(base_path('.gitignore'));

    expect($example)->toContain('SIMEDIA_DB_USERNAME=')
        ->and($example)->toContain('SIMEDIA_DB_PASSWORD=')
        ->and($example)->toContain('SIMEDIA_DB_DATABASE=')
        ->and($gitignore)->toContain('compose.env');
});

test('the example environment points at postgres for database, cache, session, and queue', function () {
    $example = file_get_contents(base_path('.env.example'));

    expect($example)->toContain('DB_CONNECTION=pgsql')
        ->and($example)->toContain('DB_HOST=127.0.0.1')
        ->and($example)->toContain('DB_PORT=5432')
        ->and($example)->toContain('CACHE_STORE=database')
        ->and($example)->toContain('SESSION_DRIVER=database')
        ->and($example)->toContain('QUEUE_CONNECTION=database')
        ->and($example)->not->toContain('REDIS_HOST=');
});

test('the documents state the php version the runtime actually uses', function () {
    $architecture = file_get_contents(base_path('docs/architecture.md'));
    $agents = file_get_contents(base_path('AGENTS.md'));

    expect($architecture)->toContain('PHP 8.4')
        ->and($architecture)->not->toContain('PHP 8.6')
        ->and($agents)->toContain('PHP 8.4')
        ->and($agents)->not->toContain('PHP 8.6');
});
