<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Upload a picture from the operator's computer.
 *
 * The file is stored on the media disk (default `public`) and answered with a public URL, because
 * Instagram fetches the media from that URL at publish time. The `image` rule reads the bytes, not
 * the MIME the client claims; SVG is excluded on purpose, since it runs script on this origin.
 *
 * The directory is a random ULID so a path cannot be guessed from a user id.
 */
class MediaController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $file = $request->file('file');

        $dimensions = @getimagesize($file->getRealPath());

        if ($dimensions === false) {
            throw ValidationException::withMessages([
                'file' => 'The file must be a valid image.',
            ]);
        }

        [$width, $height] = $dimensions;

        if ($width < 1 || $height < 1 || ($width * $height) > 40_000_000) {
            throw ValidationException::withMessages([
                'file' => 'The image dimensions are not supported.',
            ]);
        }

        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';

        $path = $file->store('media/'.Str::ulid(), $disk);

        return response()->json([
            'data' => [
                'path' => $path,
                'url' => Storage::disk($disk)->url($path),
            ],
        ], 201);
    }
}
