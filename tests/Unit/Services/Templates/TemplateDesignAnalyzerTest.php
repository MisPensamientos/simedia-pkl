<?php

use App\Services\Templates\TemplateDesignAnalyzer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function visionAnswer(array $overrides = []): array
{
    return array_merge([
        'name' => 'Editorial frame',
        'colors' => ['accent' => '#22aa88', 'tag' => '#113322', 'ink' => '#ffffff', 'footer' => '#111111', 'scrim' => 'linear-gradient(to top, #000, transparent)', 'scrimOpacity' => 60],
        'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'left', 'paddingX' => 8, 'paddingY' => 12],
        'slots' => ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => false],
    ], $overrides);
}

function visionResponse(array $answer): array
{
    return ['candidates' => [['content' => ['parts' => [['text' => json_encode($answer)]]]]]];
}

beforeEach(function () {
    config([
        'services.google_ai.api_key' => 'test-key',
        'services.google_ai.base_url' => 'https://vision.test',
        'services.google_ai.model' => 'vision-model',
    ]);
});

test('a valid vision answer is normalized', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse(visionAnswer()))]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png', 1080, 1080));

    expect($result['name'])->toBe('Editorial frame')
        ->and($result['config']['layout']['paddingX'])->toBe(8)
        ->and($result['config']['slots']['headline'])->toBeTrue();
});

test('out-of-range vision values are clamped', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse(visionAnswer([
        'colors' => ['accent' => 'not-a-color', 'scrimOpacity' => 200],
        'layout' => ['paddingX' => 99, 'paddingY' => 1, 'verticalAlign' => 'outside'],
    ])))]);

    $config = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png'))['config'];

    expect($config['colors']['scrimOpacity'])->toBe(100)
        ->and($config['layout']['paddingX'])->toBe(14)
        ->and($config['layout']['paddingY'])->toBe(6)
        ->and($config['layout']['verticalAlign'])->toBe('bottom')
        ->and($config['colors']['accent'])->toBe('oklch(0.61 0.134 161)');
});

test('invalid vision JSON is a clean provider error', function () {
    Http::fake(['vision.test/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'not json']]]]]])]);

    expect(fn () => (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png')))
        ->toThrow(RuntimeException::class);
});
