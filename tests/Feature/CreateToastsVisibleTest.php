<?php

test('the create page can actually show a toast', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // The flow is mounted inside `AppLayout`, whose Toaster is now the only one. It must not
    // install a second Toaster of its own.
    $layout = file_get_contents(resource_path('js/layouts/AppLayout.tsx'));

    expect($page)->toContain('toast.error')
        ->and($page)->not->toContain('<Toaster')
        ->and($layout)->toContain('<ThemedToaster />');
});
