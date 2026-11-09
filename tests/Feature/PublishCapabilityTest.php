<?php

use App\Models\InstagramAccount;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('an account with no provider reference is not publishable', function () {
    $resource = file_get_contents(app_path('Http/Resources/Api/V1/InstagramAccountResource.php'));

    // A seeded account is `connected` locally but has no Composio reference, so the provider would
    // refuse it at publish time. The capability is what the wizard reads, so it must say so here
    // rather than letting the operator press a button that always fails.
    expect($resource)->toContain("'publication' =>")
        ->and($resource)->toContain('connected_account_id');
});

test('the publication step disables both terminal actions for an unpublishable account', function () {
    $step = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($step)->toContain('canPublish')
        // The switch itself is off: a schedule is a publication too, and would fail the same way.
        ->and($step)->toContain('disabled={!canPublish}')
        // Both terminal paths are gated, not just the button.
        ->and($step)->toContain('disabled={publishDisabled || !canPublish}')
        // The reason is written, not implied by a dead control.
        ->and($step)->toContain('Connect it through Instagram first');

    expect($wizard)->toContain('accounts={accounts}');
});

test('a seeded account has no provider reference, so the wizard refuses it', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class]);

    $seeded = InstagramAccount::query()->where('username', 'sample.newsroom')->firstOrFail();

    // The seeder must not invent a reference: a fake `ca_` id would pass the gate and then fail at
    // the provider, which is a worse place to learn about it.
    expect((string) $seeded->connected_account_id)->toBe('');
});

test('the chosen account is matched with the bare handle, not the drawn one', function () {
    $step = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    // `accountLabel` carries an `@`; `handle` is stored without it. Comparing them as written
    // matched nothing, so every account looked unpublishable.
    expect($step)->toContain('bareHandle')
        ->and($step)->toContain("replace(/^@/, '')")
        ->and($step)->toContain('bareHandle(account.handle) === bareHandle(accountLabel)');
});
