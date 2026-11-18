<?php

use App\Services\ImageGeneration\ImageBatchRateLimiter;
use Illuminate\Support\Facades\Cache;

test('the image budget is limited and resettable', function () {
    Cache::flush();
    config(['services.image_generation.rate_limit_per_minute' => 1]);

    $limiter = app(ImageBatchRateLimiter::class);

    expect($limiter->reserve())->toBe(0)
        ->and($limiter->reserve())->toBeGreaterThan(0);

    $limiter->reset();

    expect($limiter->reserve())->toBe(0);
});
