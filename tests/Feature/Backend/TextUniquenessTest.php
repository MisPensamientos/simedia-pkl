<?php

use App\Services\Content\TextUniqueness;

test('it rejects repeated slide copy and caption sentences', function () {
    $validator = new TextUniqueness;

    $violations = $validator->violations(
        ['Cover title', 'Same title', 'Same title'],
        ['Cover body', 'Same body', 'Same body'],
        'Same body. Another caption.',
        ['#Harbour', '#harbour'],
    );

    expect($violations)->not->toBeEmpty()
        ->and(implode(' ', $violations))->toContain('repeat the same headline')
        ->and(implode(' ', $violations))->toContain('repeat the same body')
        ->and(implode(' ', $violations))->toContain('caption repeats a sentence')
        ->and(implode(' ', $violations))->toContain('hashtag #harbour is repeated');
});

test('short distinct copy is allowed', function () {
    $validator = new TextUniqueness;

    expect($validator->violations(
        ['Cover', 'Middle', 'Closing'],
        ['Opening', 'Detail', 'Closing text'],
        'A caption that is different.',
        ['#one', '#two'],
    ))->toBe([]);
});
