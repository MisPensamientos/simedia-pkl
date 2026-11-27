<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function rewriteReply(array $payload): array
{
    return ['choices' => [['message' => ['content' => json_encode($payload)]]]];
}

beforeEach(function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.base_url' => 'https://google.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
    ]);
});

test('one field can be rewritten as a hook', function () {
    Http::fake([
        'google.test/*' => Http::response(rewriteReply([
            'text' => 'Panen padi ini menyisakan satu pertanyaan.',
        ])),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/text/rewrite', [
            'action' => 'hook',
            'field' => 'cover_title',
            'text' => 'Panen padi di Hulu Sungai Utara meningkat tahun ini.',
            'max_chars' => 60,
        ])
        ->assertOk()
        ->assertJsonPath('data.text', 'Panen padi ini menyisakan satu pertanyaan.');
});

test('the rewrite endpoint validates its scope', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/text/rewrite', [
            'action' => 'write',
            'field' => 'caption',
            'text' => 'x',
            'max_chars' => 60,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['action', 'field']);
});

test('an empty model answer is refused', function () {
    Http::fake([
        'google.test/*' => Http::response(rewriteReply(['text' => '  '])),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/text/rewrite', [
            'action' => 'shorten',
            'field' => 'explanation',
            'text' => 'Teks yang cukup panjang untuk diringkas.',
            'max_chars' => 40,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['text']);
});

test('a rewrite longer than the field limit is cut at a word', function () {
    Http::fake([
        'google.test/*' => Http::response(rewriteReply([
            'text' => str_repeat('kata ', 30),
        ])),
    ]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/text/rewrite', [
            'action' => 'shorten',
            'field' => 'cover_title',
            'text' => 'Teks asli yang panjang.',
            'max_chars' => 20,
        ])
        ->assertOk();

    expect(mb_strlen($response->json('data.text')))->toBeLessThanOrEqual(20);
});
