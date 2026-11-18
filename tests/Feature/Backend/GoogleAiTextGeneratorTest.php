<?php

use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Support\Facades\Http;

function googleReply(array $payload): array
{
    return ['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]];
}

beforeEach(function () {
    config([
        'services.google_ai.api_key' => 'test-key',
        'services.google_ai.base_url' => 'https://google.test/v1beta',
        'services.google_ai.model' => 'gemini-test',
        'services.google_ai.retry_attempts' => 2,
        'services.google_ai.retry_delay_ms' => 0,
    ]);
});

test('it sends a Google generateContent request and decodes JSON', function () {
    Http::fake(['google.test/*' => Http::response(googleReply(['headline' => 'H', 'caption' => 'C']))]);

    $result = app(GoogleAiTextGenerator::class)->generate(['scope' => 'all']);

    expect($result)->toBe(['headline' => 'H', 'caption' => 'C']);
    Http::assertSent(fn ($request) => $request->url() === 'https://google.test/v1beta/models/gemini-test:generateContent'
        && $request->hasHeader('x-goog-api-key', 'test-key')
        && $request['generationConfig']['responseMimeType'] === 'application/json');
});

test('it retries a transient 429', function () {
    Http::fake(['google.test/*' => Http::sequence()
        ->pushStatus(429)
        ->push(googleReply(['headline' => 'Recovered']))]);

    expect(app(GoogleAiTextGenerator::class)->generate([]))->toBe(['headline' => 'Recovered']);
    Http::assertSentCount(2);
});

test('it reports blocked or empty responses clearly', function () {
    Http::fake(['google.test/*' => Http::response(['candidates' => []], 200)]);

    expect(fn () => app(GoogleAiTextGenerator::class)->generate([]))
        ->toThrow(RuntimeException::class, 'returned no text');
});

test('it does not call Google without configuration', function () {
    config(['services.google_ai.api_key' => null]);
    Http::fake();

    expect(fn () => app(GoogleAiTextGenerator::class)->generate([]))
        ->toThrow(RuntimeException::class, 'not configured');
    Http::assertNothingSent();
});
