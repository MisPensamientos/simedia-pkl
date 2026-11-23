<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('nav config lists the five english destinations', function () {
    $file = file_get_contents(resource_path('js/configs/navConfig.ts'));

    foreach (['Dashboard', 'Content', 'Create', 'Accounts', 'Analytics'] as $label) {
        expect($file)->toContain("label: '{$label}'");
    }

    expect($file)->not->toContain("label: 'Publication'");
});

test('nav config has no indonesian labels', function () {
    $file = file_get_contents(resource_path('js/configs/navConfig.ts'));

    foreach (['Dasbor', 'Konten', 'Akun', 'Publikasi', 'Kinerja', 'Buat'] as $label) {
        expect($file)->not->toContain("label: '{$label}'");
    }
});

test('platform config marks four read only platforms', function () {
    $file = file_get_contents(resource_path('js/configs/platforms.ts'));

    // YouTube was dropped: nothing on this stage can connect or publish to it, so listing it only
    // offered a dead option in every platform menu.
    foreach (['Instagram', 'TikTok', 'X', 'Threads', 'Facebook'] as $label) {
        expect($file)->toContain("label: '{$label}'");
    }

    expect($file)->not->toContain('YouTube')
        ->and(substr_count($file, 'readOnly: true'))->toBe(4);
});

test('nav config puts create in the header on mobile', function () {
    $nav = file_get_contents(resource_path('js/configs/navConfig.ts'));
    $bottomNav = file_get_contents(resource_path('js/components/layout/BottomNav.tsx'));
    $header = file_get_contents(resource_path('js/components/layout/Header.tsx'));

    // On a phone the bottom bar holds four destinations plus More; Create moved up into the header.
    expect($nav)->toContain('export const bottomNavItems')
        ->and($nav)->toContain('MOBILE_PRIMARY')
        ->and($nav)->toContain('moreNavItems')
        ->and($nav)->toContain('PlusIcon')
        ->and($nav)->toContain('export const createIconWeight')
        ->and($bottomNav)->toContain('bottomNavItems')
        ->and($bottomNav)->not->toContain("'/simedia/content/create'")
        ->and($header)->toContain('PlatformFlyout')
        ->and($header)->toContain('md:hidden');
});

test('shell renders for a signed in user', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/home')
        ->assertOk()
        ->assertSee('data-page', false);
});

test('the sidebar lists schedule between content and accounts', function () {
    $nav = file_get_contents(resource_path('js/configs/navConfig.ts'));

    expect($nav)->toContain("label: 'Schedule'")
        ->and($nav)->toContain("href: '/simedia/schedule'")
        // Order is what the sidebar, the bottom bar and the palette all read.
        ->and(strpos($nav, "label: 'Content'"))->toBeLessThan(strpos($nav, "label: 'Schedule'"))
        ->and(strpos($nav, "label: 'Schedule'"))->toBeLessThan(strpos($nav, "label: 'Accounts'"));
});

test('the header can pin the sidebar open', function () {
    $header = file_get_contents(resource_path('js/components/layout/Header.tsx'));
    $layout = file_get_contents(resource_path('js/layouts/AppLayout.tsx'));

    expect($header)->toContain('SidebarSimpleIcon')
        ->and($header)->toContain('onToggleSidebar')
        ->and($header)->toContain('aria-pressed={sidebarPinned}')
        ->and($layout)->toContain('const [sidebarPinned, setSidebarPinned]')
        ->and($layout)->toContain('open={false}')
        ->and($layout)->toContain('onOpenChange={() => undefined}')
        ->and(file_get_contents(resource_path('js/components/layout/Sidebar.tsx')))->toContain('(createOpen || pinned)');
});
