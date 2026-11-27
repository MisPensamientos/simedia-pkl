<?php

use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Support\Facades\Http;

function nineRouterReply(array $payload): array
{
    return ['choices' => [['message' => ['content' => json_encode($payload)]]]];
}

beforeEach(function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.base_url' => 'https://9router.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
        'services.ninerouter.retry_attempts' => 2,
        'services.ninerouter.retry_delay_ms' => 0,
    ]);
});

test('it sends a 9router chat/completions request and decodes JSON', function () {
    Http::fake(['9router.test/*' => Http::response(nineRouterReply(['headline' => 'H', 'caption' => 'C']))]);

    $result = app(GoogleAiTextGenerator::class)->generate(['scope' => 'all']);

    expect($result)->toBe(['headline' => 'H', 'caption' => 'C']);
    Http::assertSent(fn ($request) => $request->url() === 'https://9router.test/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request['response_format']['type'] === 'json_object');
});

test('it retries a transient 429', function () {
    Http::fake(['9router.test/*' => Http::sequence()
        ->pushStatus(429)
        ->push(nineRouterReply(['headline' => 'Recovered']))]);

    expect(app(GoogleAiTextGenerator::class)->generate([]))->toBe(['headline' => 'Recovered']);
    Http::assertSentCount(2);
});

test('it reports empty responses clearly', function () {
    Http::fake(['9router.test/*' => Http::response(['choices' => []], 200)]);

    expect(fn () => app(GoogleAiTextGenerator::class)->generate([]))
        ->toThrow(RuntimeException::class, 'returned no text');
});

test('it does not call 9router without configuration', function () {
    config(['services.ninerouter.api_key' => null]);
    Http::fake();

    expect(fn () => app(GoogleAiTextGenerator::class)->generate([]))
        ->toThrow(RuntimeException::class, 'not configured');
    Http::assertNothingSent();
});
