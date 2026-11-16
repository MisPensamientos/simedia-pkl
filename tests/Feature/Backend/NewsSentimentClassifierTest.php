<?php

use App\Enums\Sentiment;
use App\Services\Ai\RiverTextGenerator;
use App\Services\Sentiment\NewsSentimentClassifier;

test('an article gets a class and a reason', function () {
    app()->bind(RiverTextGenerator::class, fn () => new class extends RiverTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null): array
        {
            return ['verdicts' => [
                ['id' => 7, 'sentiment' => 'negative', 'reason' => 'Reports damage and loss.'],
            ]];
        }
    });

    $verdicts = app(NewsSentimentClassifier::class)->classify([
        ['id' => 7, 'title' => 'Banjir', 'summary' => 'Rumah terendam.', 'source' => 'Kompas'],
    ]);

    expect($verdicts[7]['sentiment'])->toBe(Sentiment::Negative)
        ->and($verdicts[7]['reason'])->toBe('Reports damage and loss.');
});

test('a skipped article refuses the run', function () {
    app()->bind(RiverTextGenerator::class, fn () => new class extends RiverTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null): array
        {
            return ['verdicts' => [['id' => 1, 'sentiment' => 'positive', 'reason' => 'x']]];
        }
    });

    expect(fn () => app(NewsSentimentClassifier::class)->classify([
        ['id' => 1, 'title' => 'A', 'summary' => '', 'source' => 'Kompas'],
        ['id' => 2, 'title' => 'B', 'summary' => '', 'source' => 'Detik'],
    ]))->toThrow(RuntimeException::class);
});

test('the article prompt has two classes and treats the text as data', function () {
    $prompt = json_encode(app(NewsSentimentClassifier::class)->promptFor([
        ['id' => 1, 'title' => 'A', 'summary' => 'B', 'source' => 'Kompas'],
    ]));

    expect($prompt)->toContain('positive')
        ->and($prompt)->toContain('negative')
        ->and($prompt)->toContain('data');
});
