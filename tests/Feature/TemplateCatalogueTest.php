<?php

/**
 * The template catalogue is a client definition, so these assertions read the source. The point is
 * that a template's colours reach the canvas: before this, `accent` was passed in and used only for
 * a screen-reader span, so every template rendered identically.
 */
test('media portal clean has three variants with different accents', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));

    foreach (['simedia-portal-pine', 'simedia-portal-ink', 'simedia-portal-ember'] as $id) {
        expect($templates)->toContain("id: '{$id}'");
    }

    foreach (['Media Portal Clean — Pine', 'Media Portal Clean — Ink', 'Media Portal Clean — Ember'] as $name) {
        expect($templates)->toContain("name: '{$name}'");
    }

    preg_match_all("#accent: '(oklch\\([^']+\\))'#", $templates, $matches);

    // Ten templates, eight unique accents: the compatibility alias shares Pine's palette, the
    // carousel newsroom shares it too, and InstaDeck uses black.
    expect(count($matches[1]))->toBe(10)
        ->and(count(array_unique($matches[1])))->toBe(8);

    preg_match_all("#id: 'simedia-portal-(pine|ink|ember)'[^}]*?accent: '(oklch\\([^']+\\))'#s", $templates, $variants);

    expect(count(array_unique($variants[2])))->toBe(3);
});

test('the original portal id stays as a compatibility alias', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));
    $wizard = file_get_contents(resource_path('js/components/simedia/accounts/AccountSetupWizard.tsx'));

    // AccountRowResource, the factory, and ContentTargetFactory all still write this id.
    expect($templates)->toContain("id: 'simedia-single-portal'")
        ->and($templates)->toContain("name: 'Media Portal Clean'");

    // The alias is the same design as Pine, so the picker offers the eight real choices only: two
    // identical cards under different names is a decision the operator cannot make.
    expect($templates)->toContain("COMPATIBILITY_TEMPLATE_IDS = ['simedia-single-portal']")
        ->and($wizard)->toContain('PICKABLE_TEMPLATES')
        // An account still carrying the alias has not chosen a template, so the step starts empty
        // rather than letting Save pass the inherited default through.
        ->and($wizard)->toContain('PICKABLE_TEMPLATES.find((template) => template.id === account.templateId)?.id ?? null');
});

test('every template carries the two canvas backgrounds its accent needs', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));

    // One entry per template id, so a template added without these fields is caught here.
    expect(substr_count($templates, 'tagBackground:'))->toBe(10)
        ->and(substr_count($templates, 'footerBackground:'))->toBe(10);
});

test('the canvas actually consumes the accent instead of hiding it in a span', function () {
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    // The variables are set on the canvas element itself, which is what makes the tag, footer and
    // CTA take the template's colour.
    expect($slide)->toContain("'--template-accent': accent")
        ->and($slide)->toContain("'--template-tag-bg': tagBackground")
        ->and($slide)->toContain("'--template-footer-bg': footerBackground")
        ->and($slide)->toContain('var(--template-accent)')
        // The old decorative span is what this change replaces.
        ->and($slide)->not->toContain('style={{ color: accent }}');
});

test('every template declares a synthetic backdrop and says so on the canvas', function () {
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    // A preview with no photo used to be a flat near-black field, which told the operator nothing
    // about what the template looks like over a picture. The substitute is drawn in code, and its
    // label states that it is not a real photo.
    expect($types)->toContain('TemplateBackdrop')
        ->and($types)->toContain("kind: 'synthetic'")
        ->and(substr_count($templates, 'backdrop:'))->toBe(10)
        ->and($templates)->toContain('Latar sintetis')
        ->and($slide)->toContain('backdrop')
        ->and($slide)->toContain('backdrop.label');
});

test('instadeck pro uses the card layout and upper-case account brand', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    expect($templates)->toContain("id: 'simedia-carousel-instadeck'")
        ->and($templates)->toContain("name: 'Editorial Card'")
        ->and($templates)->not->toContain('InstaDeck Pro')
        ->and($templates)->toContain("layout: 'instadeck-card'")
        ->and($slide)->toContain('InstaDeckCard')
        ->and($slide)->toContain("replace(/^@/, '').toUpperCase()")
        ->and($slide)->toContain("maxHeight: '78%'")
        ->and($slide)->not->toContain('slideIndex !== undefined && slideCount');
});

test('a slide without a backdrop still falls back to the plain canvas', function () {
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    // Content slides pass a real image or nothing; only the template pickers pass a backdrop.
    expect($slide)->toContain('var(--template-canvas)')
        ->and($slide)->toContain('backdrop?:');
});
