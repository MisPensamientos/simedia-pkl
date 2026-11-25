<?php

use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\Instagram\PostClassifier;
use Illuminate\Support\Facades\Log;

test('only the posts the model keeps are returned', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [
                ['short_code' => 'A', 'keep' => true],
                ['short_code' => 'B', 'keep' => false],
            ]];
        }
    });

    expect(app(PostClassifier::class)->keep([
        ['short_code' => 'A', 'caption' => 'x'], ['short_code' => 'B', 'caption' => 'y'],
    ]))->toBe(['A']);
});

test('an answer that is not the expected shape refuses the run', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['answer' => 'ok'];
        }
    });

    expect(fn () => app(PostClassifier::class)->keep([['short_code' => 'A', 'caption' => 'x']]))
        ->toThrow(RuntimeException::class);
});

test('a post the model forgot to judge is dropped', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [['short_code' => 'A', 'keep' => true]]];
        }
    });

    expect(app(PostClassifier::class)->keep([
        ['short_code' => 'A', 'caption' => 'x'], ['short_code' => 'B', 'caption' => 'y'],
    ]))->toBe(['A']);
});

test('the prompt names every reason a post must be dropped', function () {
    $prompt = json_encode(app(PostClassifier::class)->promptFor([['short_code' => 'A', 'caption' => 'x']]));

    expect($prompt)->toContain('advertisement')
        ->and($prompt)->toContain('personal')
        ->and($prompt)->toContain('location')
        ->and($prompt)->toContain('newsworthy');
});

test('the prompt drops the borderline posts the live run let through', function () {
    $prompt = json_encode(app(PostClassifier::class)->promptFor([['short_code' => 'A', 'caption' => 'x']]));

    // A real Jakarta run kept a rental-price listicle, a garage sale, and an event poster: each is
    // promotion or a listing, not something a newsroom can turn into a story.
    expect($prompt)->toContain('property listing')
        ->and($prompt)->toContain('marketplace')
        ->and($prompt)->toContain('event announcement')
        ->and($prompt)->toContain('community gathering')
        ->and($prompt)->toContain('When in doubt, drop');
});

test('the prompt asks for a reason per verdict so a drop can be audited', function () {
    $prompt = json_encode(app(PostClassifier::class)->promptFor([['short_code' => 'A', 'caption' => 'x']]));

    expect($prompt)->toContain('"reason"');
});

test('the reason a post was dropped is logged, not thrown away', function () {
    Log::spy();

    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [
                ['short_code' => 'A', 'keep' => true, 'reason' => 'reports a closure'],
                ['short_code' => 'B', 'keep' => false, 'reason' => 'property listing'],
            ]];
        }
    });

    app(PostClassifier::class)->keep([
        ['short_code' => 'A', 'caption' => 'x'], ['short_code' => 'B', 'caption' => 'y'],
    ]);

    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context): bool {
        return $message === 'Instagram posts dropped by the classifier.'
            && ($context['dropped']['B'] ?? null) === 'property listing';
    })->once();
});
