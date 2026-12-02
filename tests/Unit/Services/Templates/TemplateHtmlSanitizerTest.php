<?php

use App\Services\Templates\TemplateHtmlSanitizer;
use Tests\TestCase;

uses(TestCase::class);

test('unsafe html and attributes are removed while layout tags survive', function () {
    $html = '<div class="card" onclick="alert(1)"><script>alert(1)</script><img src="https://evil.test/x" onerror="alert(1)"><svg onload="alert(1)" viewBox="0 0 10 10"><path d="M0 0" /></svg><h1>Title</h1></div>';
    $clean = (new TemplateHtmlSanitizer)->sanitizeHtml($html);

    expect($clean)->not->toContain('<script')
        ->and($clean)->not->toContain('<img')
        ->and($clean)->not->toContain('onclick')
        ->and($clean)->not->toContain('onerror')
        ->and($clean)->not->toContain('onload')
        ->and($clean)->toContain('<h1>Title</h1>')
        ->and($clean)->toContain('<svg')
        ->and($clean)->toContain('viewbox="0 0 10 10"')
        ->and((new TemplateHtmlSanitizer)->sanitizeHtml('<div data-part="card">x</div>'))->toContain('data-part="card"');
});

test('css is scoped and external or executable rules are removed', function () {
    $css = '@import url(https://fonts.test/x); h1, p { color: yellow; background: url(https://evil.test/a.png); } @media (min-width: 1px) { body { color: red; } }';
    $clean = (new TemplateHtmlSanitizer)->sanitizeAndScopeCss($css);

    expect($clean)->not->toContain('@import')
        ->and($clean)->not->toContain('evil.test')
        ->and($clean)->toContain('.simedia-tpl-overlay h1')
        ->and($clean)->toContain('.simedia-tpl-overlay body')
        ->and($clean)->toContain('@media');
});

test('slots are detected from the placeholders that actually exist', function () {
    $slots = (new TemplateHtmlSanitizer)->detectSlots('<p>{{headline}}</p><span>{{ opening }}</span><i>{{category}}</i>');

    expect($slots)->toBe(['category' => true, 'headline' => true, 'opening' => true, 'handle' => false, 'source' => false]);
});

test('utf8 quotes survive and css comments do not break scoping', function () {
    $html = (new TemplateHtmlSanitizer)->sanitizeHtml('<div class="quote">“Hari ini”</div>');
    $css = (new TemplateHtmlSanitizer)->sanitizeAndScopeCss('/* card */ .card { color: red; } /* next */ h1 { color: white; }');

    expect($html)->toContain('“Hari ini”')
        ->and($css)->toContain('.simedia-tpl-overlay .card')
        ->and($css)->toContain('.simedia-tpl-overlay h1')
        ->and($css)->not->toContain('/*');
});

test('a duplicate overlay wrapper is unwrapped', function () {
    $html = (new TemplateHtmlSanitizer)->sanitizeHtml('<div class="simedia-tpl-overlay"><h1>Title</h1></div>');

    expect($html)->toContain('<h1>Title</h1>')
        ->and($html)->not->toContain('simedia-tpl-overlay');
});

test('svg wave preserveAspectRatio and gradient definitions survive sanitization', function () {
    $html = '<svg viewBox="0 0 1000 90" preserveAspectRatio="none"><defs><linearGradient id="g1"><stop offset="0%" stop-color="#62DDE3" stop-opacity="1" /></linearGradient></defs><path d="M0,20 Q500,90 1000,20 L1000,90 L0,90 Z" fill="url(#g1)" /></svg>';
    $clean = (new TemplateHtmlSanitizer)->sanitizeHtml($html);

    expect($clean)->toContain('preserveaspectratio="none"')
        ->and($clean)->toContain('<lineargradient id="g1">')
        ->and($clean)->toContain('stop-color="#62DDE3"');
});
