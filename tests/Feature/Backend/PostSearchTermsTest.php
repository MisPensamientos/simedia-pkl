<?php

use App\Services\Instagram\PostSearchTerms;

test('a province turns into one hashtag per keyword, in order', function () {
    $tags = PostSearchTerms::hashtags('Aceh');

    expect($tags[0])->toBe('#aceh')
        ->and($tags[1])->toBe('#bandaaceh')
        ->and(count($tags))->toBeGreaterThan(3);
});

test('a round takes its own slice of hashtags', function () {
    expect(PostSearchTerms::hashtags('Aceh', 0, 3))->toBe(['#aceh', '#bandaaceh', '#sabang'])
        ->and(PostSearchTerms::hashtags('Aceh', 3, 3))->toBe(['#lhokseumawe', '#langsa', '#meulaboh']);
});

test('a post matches only when it names a place in the province', function () {
    expect(PostSearchTerms::matches('Aceh', 'Pasar ikan di Banda Aceh pagi ini', []))->toBeTrue()
        ->and(PostSearchTerms::matches('Aceh', 'Diskon besar di Jakarta', []))->toBeFalse()
        ->and(PostSearchTerms::matches('Aceh', null, ['#sabang']))->toBeTrue();
});

test('a province absent from the catalogue has no terms', function () {
    expect(PostSearchTerms::hashtags('Atlantis'))->toBe([])
        ->and(PostSearchTerms::keywords('Atlantis'))->toBe([]);
});

test('a multi word province name becomes one tag with no spaces', function () {
    $tags = PostSearchTerms::hashtags('Sumatera Utara');

    expect($tags[0])->toBe('#sumaterautara');

    foreach ($tags as $tag) {
        expect($tag)->not->toContain(' ');
    }
});
