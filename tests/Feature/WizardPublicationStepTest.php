<?php

test('publication step leads with the canvas and states facts as label value pairs', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    expect($file)->toContain('TemplateSlide')
        ->and($file)->toContain('w-[274px]')
        ->and($file)->toContain('DetailRow')
        ->and($file)->toContain("label='Format'")
        ->and($file)->toContain("label='Slides'")
        ->and($file)->toContain("label='News source'");
});

test('publication step does not rebuild the source gallery and card stack', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    expect($file)->not->toContain('Card')
        ->and($file)->not->toContain('overflow-x-auto')
        ->and($file)->not->toContain('EmptyState');
});

test('the schedule fields collapse when the switch is off', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    // Conditional render, not CSS hiding: a closed switch must remove the fields entirely.
    expect($file)->toContain('{schedule.enabled ? (')
        ->and($file)->toContain("id='publication-schedule-fields'")
        ->and($file)->toContain("aria-controls={schedule.enabled ? 'publication-schedule-fields' : undefined}");
});

test('publication step copy is english', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    foreach (['Gambar', 'Sampul', 'Penutup', 'Simpan', 'Belum ada akun', 'Sinematik'] as $indonesian) {
        expect($file)->not->toContain($indonesian);
    }
});
