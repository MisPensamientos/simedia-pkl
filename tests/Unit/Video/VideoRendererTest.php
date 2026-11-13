<?php

use App\Services\Video\VideoRenderer;

test('a video render is refused without its template overlay', function () {
    expect(fn () => (new VideoRenderer)->render(
        'https://example.test/reel.mp4',
        '',
        ['start' => 0, 'end' => 5],
        true,
        '9/16',
    ))->toThrow(RuntimeException::class, 'template overlay');
});
