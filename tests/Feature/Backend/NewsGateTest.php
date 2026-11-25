<?php

use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\Sentiment\NewsGate;

test('the news gate keeps reported posts and drops advertisements', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [
                ['short_code' => 'NEWS', 'keep' => true, 'reason' => 'A flood report.'],
                ['short_code' => 'AD', 'keep' => false, 'reason' => 'A discount promotion.'],
            ]];
        }
    });

    expect(app(NewsGate::class)->keep([
        ['short_code' => 'NEWS', 'caption' => 'Banjir merendam jalan.'],
        ['short_code' => 'AD', 'caption' => 'Promo diskon hari ini.'],
    ]))->toBe(['NEWS']);
});

test('a post the news gate skipped is dropped rather than kept', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [['short_code' => 'A', 'keep' => true, 'reason' => 'x']]];
        }
    });

    expect(app(NewsGate::class)->keep([
        ['short_code' => 'A', 'caption' => 'x'],
        ['short_code' => 'B', 'caption' => 'y'],
    ]))->toBe(['A']);
});

test('the news gate prompt says advertisements are not news', function () {
    $prompt = json_encode(app(NewsGate::class)->promptFor([['short_code' => 'A', 'caption' => 'x']]));

    expect($prompt)->toContain('advertisement')
        ->and($prompt)->toContain('newsroom')
        ->and($prompt)->toContain('data');
});
