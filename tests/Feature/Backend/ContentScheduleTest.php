<?php

use App\Enums\ContentStatus;
use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('scheduling a draft with no connected account answers on the account field', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create(['status' => ContentStatus::Draft]);

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", [
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['instagram_account_id']])
        ->assertJsonPath('errors.instagram_account_id.0', 'This content has no connected target account.');
});

test('the create page acts on the action the wizard reported', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // `Schedule` and `Publish now` used to save a draft and nothing else.
    expect($page)->toContain('onSave={async (draft, submission)')
        ->and($page)->toContain("submission.action === 'publish'")
        ->and($page)->toContain("submission.action === 'schedule' && submission.scheduledAt")
        ->and($page)->toContain('`/api/v1/contents/${contentId}/schedule`')
        ->and($page)->toContain("'/api/v1/contents/publish'")
        // The picker gives wall-clock time; the server is told an absolute instant.
        ->and($page)->toContain('new Date(submission.scheduledAt).toISOString()')
        // Publishing checks the target's own list, so the save must carry the same links.
        ->and($page)->toContain('media_urls: media.slide_media_urls');
});

test('the wizard submission type no longer claims the schedule is unimplemented', function () {
    $types = file_get_contents(resource_path('js/types/wizard.ts'));

    expect($types)->not->toContain('until a schedule endpoint exists');
});
