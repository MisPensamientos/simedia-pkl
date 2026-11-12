<?php

test('editing a draft patches the draft it opened, never creates a new one', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // The id from `?draft=` is the row being edited. Without it the save fell through to POST and
    // left a second draft behind on every edit, which is the pile on the Content page.
    expect($page)->toContain('Number(editId)')
        // A positive integer only: `?draft=abc` must not become an id.
        ->and($page)->toContain('Number.isInteger(id) && id > 0')
        ->and($page)->toContain("draftContentId === null ? 'POST' : 'PATCH'");
});

test('the save path of an edited draft is a patch on its own id', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('`/api/v1/contents/${draftContentId}`');
});
