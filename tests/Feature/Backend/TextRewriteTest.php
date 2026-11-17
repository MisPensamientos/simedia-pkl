<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'river-test-model',
    ]);
});

test('one field can be rewritten as a hook', function () {
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode(['text' => 'Panen padi ini menyisakan satu pertanyaan.'])],
            ]],
        ]),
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
        'river.test/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['text' => '  '])]]],
        ]),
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
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'text' => str_repeat('kata ', 30),
                ])],
            ]],
        ]),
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
