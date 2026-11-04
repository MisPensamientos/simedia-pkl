<?php

use App\Models\Content;
use App\Models\ContentGeneration;
use App\Models\ContentTarget;
use App\Models\ImageGenerationBatch;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Keys the server owns are rejected, not quietly dropped.
 *
 * The columns are also out of each model's fillable list, so the payload cannot set them even if a
 * future endpoint forgets its request class. This test pins the request half of that contract.
 */
test('a client cannot set the status or ownership of a content', function () {
    $user = User::factory()->create();

    foreach ([
        'status' => 'Published',
        'user_id' => $user->id,
        'owner_id' => (string) $user->id,
        'selected_version_id' => 1,
        'draft_ready_at' => now()->toIso8601String(),
    ] as $key => $value) {
        $this->actingAs($user)->postJson('/api/v1/contents', [
            'title' => 'x',
            'content_type' => 'Single Image',
            'headline' => 'h',
            'caption' => 'c',
            'hashtags' => [],
            $key => $value,
        ])->assertStatus(422);
    }
});

test('the models keep server owned columns out of their fillable lists', function () {
    expect((new Content)->getFillable())->not->toContain('status')
        ->and((new Content)->getFillable())->not->toContain('draft_ready_at')
        ->and((new Content)->getFillable())->not->toContain('user_id')
        ->and((new Schedule)->getFillable())->not->toContain('user_id')
        ->and((new PostMetric)->getFillable())->not->toContain('user_id')
        ->and((new ContentGeneration)->getFillable())->not->toContain('user_id')
        ->and((new ImageGenerationBatch)->getFillable())->not->toContain('user_id')
        ->and((new ContentTarget)->getFillable())->not->toContain('content_id');

    // `status` on an account stays fillable on purpose: the Composio lifecycle service sets it from
    // a verified provider response, never from a request, and it is the only writer.
    expect((new InstagramAccount)->getFillable())->toContain('status');
});

test('the mutation api is rate limited', function () {
    $user = User::factory()->create();

    // The group carries `throttle:60,1`; the 61st call in a burst is refused.
    $status = 200;

    for ($attempt = 0; $attempt < 61; $attempt++) {
        $status = $this->actingAs($user)->getJson('/api/v1/news?limit=1')->status();
    }

    expect($status)->toBe(429);
});
