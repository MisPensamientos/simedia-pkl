<?php

use App\Models\User;
use App\Services\Templates\TemplateDesignAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

test('HIGH-1: command palette opens the create modal instead of visiting a 404 route', function () {
    $palette = file_get_contents(resource_path('js/components/layout/CommandPalette.tsx'));

    expect($palette)->toContain('useCreate')
        ->and($palette)->toContain("item.href === '/simedia/content/create'")
        ->and($palette)->toContain('openCreate()');
});

test('HIGH-2: template design analyzer normalizes base url without /v1 and falls back on 404 vision model', function () {
    config([
        'services.ninerouter.api_key' => 'secret-vision-key-xyz',
        'services.ninerouter.base_url' => 'https://9router-no-v1.test',
        'services.ninerouter.vision_model' => 'retired-vision-model',
        'services.ninerouter.model' => 'active-default-model',
    ]);

    Log::spy();

    Http::fake([
        'https://9router-no-v1.test/v1/chat/completions' => Http::sequence()
            ->push(['error' => ['message' => 'Model retired-vision-model not found']], 404)
            ->push([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'name' => 'Fallback Vision Template',
                            'layers' => [
                                [
                                    'id' => 'slot-headline',
                                    'type' => 'slot',
                                    'name' => 'Headline',
                                    'slotKey' => 'headline',
                                    'x' => 6,
                                    'y' => 70,
                                    'width' => 88,
                                    'fontSize' => 42,
                                    'color' => '#FFFFFF',
                                ],
                            ],
                        ]),
                    ],
                ]],
            ], 200),
    ]);

    $result = app(TemplateDesignAnalyzer::class)->analyze(
        UploadedFile::fake()->image('ref.png', 400, 500),
        ['category' => false, 'headline' => true, 'opening' => false, 'handle' => false, 'source' => false],
    );

    expect($result['name'])->toBe('Fallback Vision Template')
        ->and($result['config']['layers'])->toHaveCount(1);

    Http::assertSentCount(2);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://9router-no-v1.test/v1/chat/completions'
        && ($request->data()['model'] ?? null) === 'active-default-model');

    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
        $serialized = json_encode($context) ?: '';

        return $message === '9router Vision rejected request'
            && ($context['status'] ?? null) === 404
            && ($context['model'] ?? null) === 'retired-vision-model'
            && ! str_contains($serialized, 'secret-vision-key-xyz');
    });
});

test('HIGH-3 & MEDIUM-2 & MEDIUM-6: manual template editor prevents mobile overflow, keeps readable layer names, and widens background input', function () {
    $workspace = file_get_contents(resource_path('js/components/simedia/templates/TemplateManualWorkspace.tsx'));
    $list = file_get_contents(resource_path('js/components/simedia/templates/TemplateLayerList.tsx'));
    $palette = file_get_contents(resource_path('js/components/simedia/templates/TemplateLayerPalette.tsx'));
    $inspector = file_get_contents(resource_path('js/components/simedia/templates/TemplateLayerInspector.tsx'));
    $scrollArea = file_get_contents(resource_path('js/components/ui/scroll-area.tsx'));

    expect($workspace)->toContain('grid-cols-[minmax(0,1fr)]')
        ->and($workspace)->toContain('w-full min-w-0 max-w-full overflow-hidden')
        ->and($workspace)->toContain('px-11 sm:px-12')
        ->and($scrollArea)->toContain('[&>div]:min-w-0! [&>div]:w-full!')
        ->and($palette)->toContain('flex w-full min-w-0 flex-col gap-4')
        ->and($list)->toContain('flex w-full min-w-0 flex-col gap-1 rounded-lg border')
        ->and($list)->toContain('tText(layer.name)')
        ->and($inspector)->toContain('h-8 w-30 font-mono text-xs');
});

test('MEDIUM-1 & LOW-2: templates page confirms before deleting and avoids duplicate headings', function () {
    $page = file_get_contents(resource_path('js/pages/templates.tsx'));

    expect($page)->toContain('pendingDelete')
        ->and($page)->toContain("t('Delete template?')")
        ->and($page)->toContain("t('Your templates')")
        ->and($page)->not->toContain("<h2 className='font-heading text-lg font-medium'>{t('Templates')}</h2>");
});

test('MEDIUM-3: indonesian dictionary and components translate template, search, and analytics strings', function () {
    $dict = file_get_contents(resource_path('js/lib/i18n/id.ts'));
    $builder = file_get_contents(resource_path('js/components/simedia/templates/TemplateBuilderDialog.tsx'));
    $chart = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));

    foreach ([
        'Search across news and social platforms',
        'Enter a keyword to search across news articles, Instagram, TikTok, X, Facebook, and Threads at once.',
        'Upload a reference image and click Generate template.',
        'Preview · {role} · {aspect}',
        'Slide {current} of {total}',
        'Category badge',
        'Account handle',
        'Custom text',
        'Bottom gradient',
    ] as $key) {
        expect($dict)->toContain($key);
    }

    expect($builder)->toContain("{t('Choose reference image')}")
        ->and($builder)->toContain("{t('Generate template')}")
        ->and($builder)->toContain("{t('Reset positions')}")
        ->and($builder)->toContain("{t('Refine')}")
        ->and($builder)->toContain('closeLabel={t(\'Close\')}')
        ->and($chart)->toContain("title={t('No metrics in this period')}")
        ->and($chart)->toContain("description={t('No post in this window has views, likes, or comments yet. Try a longer period.')}");
});

test('MEDIUM-4: schedule disables add drafts when empty and keeps add dialog mounted', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain('disabled={!hasWaitingDrafts}')
        ->and($page)->toContain("t('Create draft')");
});

test('MEDIUM-5: command dialog keeps its sr-only heading inside DialogContent', function () {
    $command = file_get_contents(resource_path('js/components/ui/command.tsx'));

    $contentPos = strpos($command, '<DialogContent');
    $headerPos = strpos($command, '<DialogHeader className="sr-only">');

    expect($contentPos)->not->toBeFalse()
        ->and($headerPos)->not->toBeFalse()
        ->and($headerPos)->toBeGreaterThan($contentPos);
});

test('LOW-1 & LOW-2 & LOW-3: create modal handles Escape and empty CTA, content keeps filters visible, and accounts shows read-only platforms when empty', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $accountStep = file_get_contents(resource_path('js/components/simedia/create/CreateAccountDialog.tsx'));
    $content = file_get_contents(resource_path('js/pages/content.tsx'));
    $accounts = file_get_contents(resource_path('js/pages/accounts.tsx'));
    $strip = file_get_contents(resource_path('js/components/simedia/accounts/AccountPlatformsStrip.tsx'));
    $search = file_get_contents(resource_path('js/pages/search.tsx'));

    expect($setup)->toContain("event.key !== 'Escape'")
        ->and($setup)->toContain("router.visit('/simedia/accounts')")
        ->and($accountStep)->toContain("t('Go to Accounts')")
        ->and(strpos($content, '<ContentFilters'))->toBeLessThan(strpos($content, '{isEmpty ? ('))
        ->and(strpos($content, '<ContentTabs'))->toBeLessThan(strpos($content, '{isEmpty ? ('))
        ->and($accounts)->toContain('AccountPlatformsStrip')
        ->and($strip)->toContain("t('Read only')")
        ->and($search)->toContain('h-11 pl-9 lg:h-10');
});

test('LOW-4: missing api content returns clean 404 json without exposing internal model class names', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->getJson('/api/v1/contents/99999999')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Resource not found.']);

    expect($response->getContent())->not->toContain('App\\Models\\Content');
});

test('LOW-4: template sample photo points to a bundled local asset rather than external unsplash', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));

    expect($templates)->toContain("TEMPLATE_SAMPLE_PHOTO_URL = '/images/styles/editorial.webp'")
        ->and($templates)->not->toContain('images.unsplash.com')
        ->and(public_path('images/styles/editorial.webp'))->toBeFile();
});
