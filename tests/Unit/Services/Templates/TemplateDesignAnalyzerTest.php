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
    return ['choices' => [['message' => ['content' => json_encode($answer)]]]];
}

beforeEach(function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.base_url' => 'https://vision.test/v1',
        'services.ninerouter.model' => 'vision-model',
        'services.ninerouter.vision_model' => null,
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
    Http::fake(['vision.test/*' => Http::response(['choices' => [['message' => ['content' => 'not json']]]])]);

    expect(fn () => (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png')))
        ->toThrow(RuntimeException::class);
});

test('vision html is sanitized and slots follow the placeholders', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'name' => 'Blue card',
        'html' => '<script>alert(1)</script><div class="card" onclick="x()"><h1>{{headline}}</h1><p>{{opening}}</p><span>{{category}}</span></div>',
        'css' => 'body { color: red; } h1 { color: yellow; background: url(https://evil.test/x.png); }',
    ]))]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png'));

    expect($result['config']['html'])->not->toContain('<script')
        ->and($result['config']['html'])->not->toContain('onclick')
        ->and($result['config']['css'])->not->toContain('evil.test')
        ->and($result['config']['css'])->toContain('.simedia-tpl-overlay body')
        ->and($result['config']['slots'])->toBe(['category' => true, 'headline' => true, 'opening' => true, 'handle' => false, 'source' => false]);
});

test('refine sends the current overlay and returns sanitized html', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'html' => '<div><h1>{{headline}}</h1><script>bad()</script></div>',
        'css' => 'h1 { font-size: 10cqw; }',
    ]))]);

    $result = (new TemplateDesignAnalyzer)->refine('<div></div>', '.x{}', 'Make it blue');

    expect($result['html'])->not->toContain('<script')
        ->and($result['css'])->toContain('.simedia-tpl-overlay h1');
});

test('the analysis prompt only allows the requested slots', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'name' => 'Blue card',
        'html' => '<h1>{{headline}}</h1><p>{{opening}}</p><span>{{handle}}</span>',
        'css' => 'h1 { color: white; }',
    ]))]);

    (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png'), [
        'category' => false,
        'headline' => true,
        'opening' => true,
        'handle' => true,
        'source' => false,
    ]);

    Http::assertSent(function ($request) {
        $text = (string) data_get($request->data(), 'messages.0.content.0.text', '');

        return str_contains($text, 'You MUST include EVERY ONE of these placeholders')
            && str_contains($text, 'tpl-root')
            && str_contains($text, 'data-part=')
            && str_contains($text, '{{headline}}')
            && str_contains($text, 'Never include')
            && str_contains($text, '{{category}}')
            && str_contains($text, '{{source}}');
    });
});

test('missing active slots trigger one self-repair with the reference image', function () {
    Http::fake(['vision.test/*' => Http::sequence()
        ->push(visionResponse([
            'name' => 'Blue card',
            'html' => '<div data-part="card"><p>{{opening}}</p><span>{{category}}</span><span>{{handle}}</span><span>{{source}}</span></div>',
            'css' => '.card { color: #fff; }',
        ]))
        ->push(visionResponse([
            'html' => '<div data-part="card"><h1>{{headline}}</h1><p>{{opening}}</p><span>{{category}}</span><span>{{handle}}</span><span>{{source}}</span></div>',
            'css' => '.card { color: #fff; }',
        ])),
    ]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png', 1080, 1080));

    expect($result['config']['html'])->toContain('{{headline}}')
        ->and($result['config']['slots']['headline'])->toBeTrue();

    Http::assertSentCount(2);
    Http::assertSent(function ($request) {
        return str_contains((string) data_get($request->data(), 'messages.0.content.0.text', ''), 'The first pass missed these required slots: {{headline}}')
            && data_get($request->data(), 'messages.0.content.1.type') === 'image_url';
    });
});

test('an opaque background on the root overlay triggers one structural self-repair', function () {
    Http::fake(['vision.test/*' => Http::sequence()
        ->push(visionResponse([
            'name' => 'Opaque card',
            'html' => '<div class="tpl-root"><div data-part="panel"><div data-part="card"><h1>{{headline}}</h1><p>{{opening}}</p><span>{{category}}</span><span>{{handle}}</span><span>{{source}}</span></div></div></div>',
            'css' => '.simedia-tpl-overlay { background: #0B122A; } .card { background: #1D3A8A; }',
        ]))
        ->push(visionResponse([
            'html' => '<div class="tpl-root"><div data-part="panel"><div data-part="card"><h1>{{headline}}</h1><p>{{opening}}</p><span>{{category}}</span><span>{{handle}}</span><span>{{source}}</span></div></div></div>',
            'css' => '.tpl-root { background: transparent; } .panel { background: #0B122A; } .card { background: #1D3A8A; }',
        ])),
    ]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png', 1080, 1080));

    expect($result['config']['css'])->toContain('.tpl-root{ background: transparent; }')
        ->and($result['config']['css'])->not->toContain('.simedia-tpl-overlay{ background: #0B122A; }');

    Http::assertSentCount(2);
});

test('role-aware analysis and refine add role guidance to both prompts', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'name' => 'Content slide',
        'html' => '<div class="tpl-root"><h1>{{headline}}</h1><p>{{opening}}</p></div>',
        'css' => '.tpl-root { color: white; }',
    ]))]);
    $analyzer = new TemplateDesignAnalyzer;

    $analyzer->analyze(UploadedFile::fake()->image('reference.png'), [
        'category' => false,
        'headline' => true,
        'opening' => true,
        'handle' => false,
        'source' => false,
    ], 'content');

    Http::assertSent(function ($request) {
        return str_contains((string) data_get($request->data(), 'messages.0.content.0.text', ''), 'This is a CONTENT slide');
    });

    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'html' => '<h1>{{headline}}</h1><p>{{opening}}</p><span>{{handle}}</span>',
        'css' => '.cta { color: yellow; }',
    ]))]);

    $analyzer->refine('<h1>{{headline}}</h1>', '.cta{}', 'Make the closing line smaller', [
        'category' => false,
        'headline' => true,
        'opening' => true,
        'handle' => true,
        'source' => false,
    ], 'cta');

    Http::assertSent(function ($request) {
        return str_contains((string) data_get($request->data(), 'messages.0.content', ''), 'This is the CLOSING/CTA slide');
    });
});

test('vision detects a brand logo in the reference and emits a positioned logo placeholder layer', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'name' => 'Kabar Tanbu Style',
        'html' => '<div class="tpl-root"><div data-part="card"><h1>{{headline}}</h1><p>{{opening}}</p></div></div>',
        'css' => '.tpl-root { background: transparent; } .card { background: #ffffff; }',
        'logo' => [
            'detected' => true,
            'x' => 76,
            'y' => 6,
            'width' => 18,
            'height' => 18,
            'shape' => 'circle',
            'objectFit' => 'cover',
            'background' => 'transparent',
        ],
    ]))]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png', 1080, 1350));

    expect($result['logo_detected'])->toBeTrue()
        ->and($result['config']['layers'])->toHaveCount(1)
        ->and($result['config']['layers'][0]['type'])->toBe('logo')
        ->and($result['config']['layers'][0]['src'])->toBe('')
        ->and($result['config']['layers'][0]['x'])->toBe(76.0)
        ->and($result['config']['layers'][0]['y'])->toBe(6.0)
        ->and($result['config']['layers'][0]['width'])->toBe(18.0)
        ->and($result['config']['layers'][0]['height'])->toBe(18.0)
        ->and($result['config']['layers'][0]['borderRadius'])->toBe(999)
        ->and($result['config']['layers'][0]['objectFit'])->toBe('cover');
});

test('vision omits logo layer when no brand logo is detected', function () {
    Http::fake(['vision.test/*' => Http::response(visionResponse([
        'name' => 'No logo layout',
        'html' => '<div class="tpl-root"><div data-part="card"><h1>{{headline}}</h1></div></div>',
        'css' => '.tpl-root { background: transparent; }',
        'logo' => ['detected' => false],
    ]))]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('reference.png', 1080, 1350));

    expect($result['logo_detected'])->toBeFalse()
        ->and($result['config'])->not->toHaveKey('layers');
});

test('vision prompt supports split-3-band, framed-cutout, curved-wave, and preserves logo layer during self-repair', function () {
    Http::fake(['vision.test/*' => Http::sequence()
        ->push(visionResponse([
            'name' => 'Kabar Tanbu 3-Band',
            'analysis' => [
                'archetype' => 'split-3-band',
                'photoWindow' => ['topPct' => 30, 'bottomPct' => 70, 'leftPct' => 0, 'rightPct' => 100],
            ],
            'html' => '<div class="tpl-root"><div data-part="panel"><p>{{opening}}</p></div></div>',
            'css' => '.tpl-root { display: grid; grid-template-rows: 30% 40% 30%; background: transparent; }',
            'logo' => [
                'detected' => true,
                'x' => 77,
                'y' => 12,
                'width' => 20,
                'height' => 20,
                'shape' => 'circle',
            ],
        ]))
        ->push(visionResponse([
            'html' => '<div class="tpl-root"><div data-part="panel"><h1>{{headline}}</h1></div><div class="photo-slot"></div><div data-part="card"><p>{{opening}}</p><span>{{category}}</span><span>{{handle}}</span><span>{{source}}</span></div></div>',
            'css' => '.tpl-root { display: grid; grid-template-rows: 30% 40% 30%; background: transparent; } .photo-slot { background: transparent; }',
        ])),
    ]);

    $result = (new TemplateDesignAnalyzer)->analyze(UploadedFile::fake()->image('kabar-tanbu.jpg', 1080, 1350));

    expect($result['logo_detected'])->toBeTrue()
        ->and($result['config']['layers'])->toHaveCount(1)
        ->and($result['config']['layers'][0]['x'])->toBe(77.0)
        ->and($result['config']['html'])->toContain('{{headline}}');

    Http::assertSent(function ($request) {
        $text = (string) data_get($request->data(), 'messages.0.content.0.text', '');

        return str_contains($text, 'split-3-band')
            && str_contains($text, 'framed-cutout')
            && str_contains($text, 'curved-wave-bottom')
            && str_contains($text, 'stripes');
    });
});

test('vision decomposes every visual object into individual editable layers and refines layers', function () {
    Http::fake(['vision.test/*' => Http::sequence()
        ->push(visionResponse([
            'name' => 'Kabar Tanbu Multi-Layer',
            'layers' => [
                ['id' => 'top-bg', 'type' => 'shape', 'name' => 'Top white header', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 37, 'shapeKind' => 'rectangle', 'background' => '#FFFFFF'],
                ['id' => 'top-line', 'type' => 'shape', 'name' => 'Top hairline', 'x' => 0, 'y' => 6.5, 'width' => 76, 'height' => 0.4, 'shapeKind' => 'line', 'background' => '#111111'],
                ['id' => 'orange-box', 'type' => 'shape', 'name' => 'Orange headline box', 'x' => 0, 'y' => 11, 'width' => 75, 'height' => 26, 'shapeKind' => 'rectangle', 'background' => '#F36F21'],
                ['id' => 'stripes-left', 'type' => 'shape', 'name' => 'Left diagonal stripes', 'x' => 0, 'y' => 87, 'width' => 3.8, 'height' => 35, 'shapeKind' => 'stripes', 'background' => '#F36F21'],
                ['id' => 'logo-1', 'type' => 'logo', 'name' => 'Brand logo', 'x' => 77.5, 'y' => 13, 'width' => 20, 'height' => 20, 'shape' => 'circle'],
                ['id' => 'slot-headline', 'type' => 'slot', 'name' => 'Headline', 'slotKey' => 'headline', 'x' => 3, 'y' => 13.5, 'width' => 69, 'fontSize' => 34, 'fontWeight' => 800, 'color' => '#FFFFFF'],
                ['id' => 'slot-opening', 'type' => 'slot', 'name' => 'Opening', 'slotKey' => 'opening', 'x' => 6, 'y' => 90, 'width' => 86, 'fontSize' => 22, 'fontWeight' => 600, 'color' => '#111111'],
            ],
        ]))
        ->push(visionResponse([
            'layers' => [
                ['id' => 'wave-1', 'type' => 'shape', 'name' => 'Cyan wave', 'x' => 0, 'y' => 72, 'width' => 100, 'height' => 9, 'shapeKind' => 'wave', 'background' => '#62DDE3'],
                ['id' => 'logo-1', 'type' => 'logo', 'name' => 'Brand logo', 'x' => 4, 'y' => 4, 'width' => 14, 'height' => 14, 'shape' => 'circle', 'src' => '/storage/media/templates/assets/keepme.png'],
                ['id' => 'slot-headline', 'type' => 'slot', 'name' => 'Headline', 'slotKey' => 'headline', 'x' => 8, 'y' => 84, 'width' => 84, 'fontSize' => 40, 'color' => '#111111'],
            ],
        ])),
    ]);

    $result = (new TemplateDesignAnalyzer)->analyze(
        UploadedFile::fake()->image('kabar-tanbu.jpg', 1080, 1350),
        ['category' => false, 'headline' => true, 'opening' => true, 'handle' => false, 'source' => false],
    );

    expect($result['logo_detected'])->toBeTrue()
        ->and($result['config'])->not->toHaveKey('html')
        ->and($result['config']['layers'])->toHaveCount(7)
        ->and($result['config']['layers'][3]['shapeKind'])->toBe('stripes')
        ->and($result['config']['layers'][4]['type'])->toBe('logo')
        ->and($result['config']['layers'][4]['src'])->toBe('')
        ->and($result['config']['layers'][4]['borderRadius'])->toBe(999)
        ->and($result['config']['slots'])->toBe(['category' => false, 'headline' => true, 'opening' => true, 'handle' => false, 'source' => false]);

    $refined = (new TemplateDesignAnalyzer)->refineLayers(
        $result['config']['layers'],
        'Turn into cyan wave layout',
        ['category' => false, 'headline' => true, 'opening' => false, 'handle' => false, 'source' => false],
    );

    expect($refined['layers'])->toHaveCount(3)
        ->and($refined['layers'][0]['shapeKind'])->toBe('wave')
        ->and($refined['layers'][1]['src'])->toBe('/storage/media/templates/assets/keepme.png');
});
