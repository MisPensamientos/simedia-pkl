<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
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
        $file = $request->file('file');
        $mime = $file === null ? '' : (@mime_content_type($file->getRealPath()) ?: (string) $file->getMimeType());
        $isVideo = $file !== null && (
            str_starts_with($mime, 'video/')
            || in_array(strtolower($file->getClientOriginalExtension()), ['mp4', 'mov'], true)
        );

        $request->validate([
            'file' => $isVideo
                ? ['required', 'file', 'mimetypes:video/mp4,video/quicktime', 'max:307200']
                : ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $file = $request->file('file');

        if (! $isVideo) {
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
        }

        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';

        $path = $file->store('media/'.Str::ulid(), $disk);

        return response()->json([
            'data' => [
                'path' => $path,
                'url' => Storage::disk($disk)->url($path),
                'kind' => $isVideo ? 'video' : 'image',
                'mime' => $mime,
            ],
        ], 201);
    }

    /**
     * Copy a public picture onto this origin and answer its local URL.
     *
     * The canvas export needs every image it draws to be readable without tainting it, and most
     * picture hosts send no CORS headers. Only public http(s) images are fetched: a host that
     * resolves to this machine or a private range is refused, so the endpoint cannot be used to
     * reach services the browser could not.
     */
    public function proxy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'starts_with:http://,https://', 'url', 'max:2048'],
        ]);

        $url = (string) $validated['url'];

        // A picture already on this app's own media disk needs no copy, and in development that
        // address (MEDIA_PUBLIC_URL) is often not reachable from the server itself. Answering it
        // unchanged keeps the export working with a tunnel and without one.
        $disk = config('filesystems.media_disk', 'public');
        $disk = is_string($disk) && $disk !== '' ? $disk : 'public';
        $base = rtrim((string) Storage::disk($disk)->url(''), '/');

        if ($base !== '' && str_starts_with($url, $base.'/')) {
            // Answered as a path on this origin: the canvas needs a same-origin picture to read, and
            // `public/storage` already serves the disk. In development the public host is often a
            // tunnel that the server itself cannot reach, so copying it would fail for no gain.
            return response()->json([
                'data' => ['path' => null, 'url' => '/storage/'.ltrim(substr($url, strlen($base)), '/')],
            ], 201);
        }

        if (! $this->isPublicHost($url)) {
            throw ValidationException::withMessages(['url' => 'The picture must be on a public host.']);
        }

        $response = Http::timeout(20)->get($url);

        if (! $response->successful()) {
            throw ValidationException::withMessages(['url' => 'The picture could not be downloaded.']);
        }

        $type = (string) $response->header('Content-Type');

        if (! str_starts_with($type, 'image/')) {
            throw ValidationException::withMessages(['url' => 'The address must point at an image.']);
        }

        $bytes = $response->body();

        if (strlen($bytes) > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['url' => 'The picture is too large.']);
        }

        $extension = match (true) {
            str_contains($type, 'png') => 'png',
            str_contains($type, 'webp') => 'webp',
            str_contains($type, 'gif') => 'gif',
            default => 'jpg',
        };

        $path = 'media/'.Str::ulid().'.'.$extension;

        Storage::disk($disk)->put($path, $bytes);

        // A path, not the disk's URL: that URL is built from `MEDIA_PUBLIC_URL`, which in development
        // is a different host from the one the browser is on. A cross-origin picture taints the
        // export canvas and the render fails with a CORS error, which is exactly what happened.
        return response()->json([
            'data' => [
                'path' => $path,
                'url' => '/storage/'.$path,
            ],
        ], 201);
    }

    /** False for loopback, private literals, and hosts the resolver puts in a private range. */
    private function isPublicHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : gethostbynamel($host);

        if ($addresses === false || $addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
