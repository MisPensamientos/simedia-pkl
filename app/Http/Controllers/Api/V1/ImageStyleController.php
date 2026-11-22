<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ImageStyle;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * The image style catalogue, read straight from the enum.
 *
 * The picker renders whatever this returns, so a new style reaches both the reference step and the
 * media tab without a frontend release. The list never changes at runtime, so it is cached.
 */
class ImageStyleController extends Controller
{
    public function index(): JsonResponse
    {
        $styles = Cache::remember(
            'image-styles:catalogue',
            now()->addHour(),
            static fn (): array => ImageStyle::options(),
        );

        return response()->json(['data' => $styles]);
    }
}
