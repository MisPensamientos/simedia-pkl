<?php

test('ui primitives are present', function () {
    $files = glob(resource_path('js/components/ui/*.tsx'));

    expect(count($files))->toBeGreaterThanOrEqual(19);
});

test('simedia compositions export the five components', function () {
    $file = file_get_contents(resource_path('js/components/simedia/SimediaUi.tsx'));

    foreach (['SimediaPageHeader', 'SimediaSection', 'SimediaErrorBanner', 'SimediaEmptyState', 'SimediaBadgeRow'] as $name) {
        expect($file)->toContain("export const {$name}");
    }
});

test('compositions carry no indonesian copy', function () {
    $file = file_get_contents(resource_path('js/components/simedia/SimediaUi.tsx'));

    expect($file)->not->toContain('Terjadi kesalahan')
        ->and($file)->not->toContain('Modul belum tersedia');
});

test('status icons stay bright and legible in pending and unknown states', function () {
    $icon = file_get_contents(resource_path('js/components/simedia/content/ContentStatusIcon.tsx'));
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));
    $badge = file_get_contents(resource_path('js/components/simedia/CardIconBadge.tsx'));
    $schedule = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCard.tsx'));

    expect($icon)->toContain("Pending: { icon: CircleNotchIcon, className: 'text-foreground'")
        ->and($icon)->toContain("Sending: { icon: PaperPlaneTiltIcon, className: 'text-brand'")
        ->and($icon)->toContain("Unknown: { icon: WarningCircleIcon, className: 'text-foreground'")
        ->and($tile)->toContain("iconClassName='size-4'")
        ->and($badge)->toContain('bg-background/90 text-foreground flex size-7 items-center justify-center rounded-full')
        ->and($schedule)->toContain("ContentStatusIcon state={status} className='size-3.5'");
});
