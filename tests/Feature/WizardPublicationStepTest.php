<?php

test('publication step leads with the canvas and states facts as label value pairs', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    expect($file)->toContain('TemplateSlide')
        ->and($file)->toContain('md:w-[19.5rem] lg:w-[24rem]')
        ->and($file)->toContain('DetailRow')
        ->and($file)->toContain("label={t('Format')}")
        ->and($file)->toContain("label={t('Slides')}")
        ->and($file)->toContain("label={t('News source')}");
});

test('the slide track lets the parent clip every slide', function () {
    $track = file_get_contents(resource_path('js/components/simedia/SlideTrack.tsx'));

    expect($track)->toContain('overflow-visible')
        ->and($track)->not->toContain('w-full overflow-hidden transition');
});

test('publication fills missing slide rows so every tab has a canvas', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    expect($file)->toContain('slidesFor(total, draft.slides)')
        ->and($file)->toContain('const row = slides[slideIndex] ?? null')
        ->and($file)->toContain('key={slides[slideIndex]?.id ?? slideIndex}')
        ->and($file)->toContain('slides.length - 1');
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
