<?php

test('the create page can actually show a toast', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    // `toast.error` on this page never appeared: the page renders its own `<main>` instead of
    // `AppLayout`, and the Toaster lives inside that layout. Every failure, including a refused
    // publish, was silent.
    expect($page)->toContain("from '@/components/ui/sonner'")
        ->and($page)->toContain('<Toaster');
});
