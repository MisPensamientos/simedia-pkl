<?php

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('the news identity index accepts its expression on the active driver', function () {
    $indexes = collect(Schema::getIndexes('news_items'))->pluck('name');

    expect($indexes)->toContain('news_items_url_scope_location_id_unique');
});

test('a national article can be stored once but not twice', function () {
    $row = [
        'scope' => 'national', 'location_id' => null, 'source' => 'Antara',
        'title' => 'Sample', 'summary' => 'Sample', 'url' => 'https://example.test/a',
        'published_at' => now(), 'is_breaking' => false,
    ];

    NewsItem::query()->create($row);

    expect(fn () => NewsItem::query()->create($row))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the schedules table carries a unique key per content and account', function () {
    $indexes = collect(Schema::getIndexes('schedules'))->pluck('name');

    expect($indexes)->toContain('schedules_content_id_instagram_account_id_unique');
});

test('a second schedule for the same content and account is refused by the database', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $account = InstagramAccount::factory()->for($user)->create();

    Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
    ]);

    expect(fn () => Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
    ]))->toThrow(UniqueConstraintViolationException::class);
});
