<?php

use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the templates page lists only the caller custom templates', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    foreach ([$user, $other] as $owner) {
        $template = new Template;
        $template->forceFill([
            'user_id' => $owner->id,
            'slug' => 'custom-'.strtolower((string) Str::ulid()),
            'name' => 'Template '.$owner->id,
            'content_type' => 'Carousel',
            'config' => [],
        ])->save();
    }

    $this->actingAs($user)->get('/simedia/templates')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('templates')
            ->has('customTemplates', 26)
            ->where('customTemplates', fn ($templates): bool => collect($templates)->contains(
                fn (array $template): bool => $template['name'] === 'Template '.$user->id
            ))
            ->where('customTemplates', fn ($templates): bool => collect($templates)->doesntContain(
                fn (array $template): bool => $template['name'] === 'Template '.$other->id
            )));
});

test('a guest cannot open templates', function () {
    $this->get('/simedia/templates')->assertRedirect('/login');
});

test('the templates UI carries the builder and navigation', function () {
    $page = file_get_contents(resource_path('js/pages/templates.tsx'));
    $builder = file_get_contents(resource_path('js/components/simedia/templates/TemplateBuilderDialog.tsx'));
    $nav = file_get_contents(resource_path('js/configs/navConfig.ts'));

    expect($page)->toContain('TemplateBuilderDialog')
        ->and($page)->toContain('No templates yet')
        ->and($page)->not->toContain('Restore defaults')
        ->and($page)->not->toContain('PlusIcon')
        ->and($page)->not->toContain('Built-in templates')
        ->and($page)->not->toContain('Duplicate')
        ->and($page)->toContain('Preview available templates or create a new one')
        ->and($builder)->toContain('ScrollArea')
        ->and($builder)->toContain('/api/v1/templates/analyze')
        ->and($builder)->toContain('/api/v1/templates/refine')
        ->and($builder)->toContain('Refine with AI')
        ->and($builder)->toContain('Advanced: Edit HTML / CSS')
        ->and($builder)->toContain('Active slots')
        ->and($builder)->toContain('Generate template')
        ->and($builder)->toContain('Save template')
        ->and($builder)->toContain('config.html?.trim()')
        ->and($nav)->toContain("label: 'Templates'")
        ->and($nav)->toContain('/simedia/templates');
});

test('the manual template workspace supports AI Vision generation from an uploaded reference image', function () {
    $workspace = file_get_contents(resource_path('js/components/simedia/templates/TemplateManualWorkspace.tsx'));

    expect($workspace)->toContain('/api/v1/templates/analyze')
        ->and($workspace)->toContain('/api/v1/templates/refine')
        ->and($workspace)->toContain("t('AI from reference')")
        ->and($workspace)->toContain("t('Upload reference image')")
        ->and($workspace)->toContain("t('Generate template')")
        ->and($workspace)->toContain('layers: JSON.stringify(activeConfig.layers)');
});
