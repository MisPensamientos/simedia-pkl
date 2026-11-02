<?php

test('the source dialog selects first and advances with next', function () {
    $file = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    expect($file)->toContain('Switch')
        ->and($file)->toContain('aria-expanded')
        ->and($file)->toContain('aria-controls')
        ->and($file)->toContain('canNext')
        ->and($file)->toContain('disabled={!canNext}')
        ->and($file)->toContain("'Nasional'")
        ->and($file)->toContain("'Lokal'")
        ->and($file)->not->toContain('onClick={() => onSelect(source.value');
});
