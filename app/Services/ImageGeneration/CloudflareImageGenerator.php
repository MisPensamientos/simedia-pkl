<?php

namespace App\Services\ImageGeneration;

use App\Contracts\ImageGeneration\GeneratedImage;
use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Exceptions\ImageProviderQuotaExhaustedException;
use App\Exceptions\ImageProviderRateLimitedException;
use App\Exceptions\ImageProviderUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cloudflare Workers AI, FLUX.1 [schnell].
 *
 * This is the only image provider. Schnell accepts a prompt and a step count — any other property
 * is rejected with HTTP 400 — and answers with a square 1024×1024 image that the template crops.
 * The prompt is written by `ImagePromptBuilder` and forwarded as-is: this adapter only strips
 * provider directives and enforces the length cap, so there is one source of prompt truth instead
 * of two that overwrite each other.
 *
 * Credentials are read from config only and never appear in an exception, a log line, or a response.
 */
final class CloudflareImageGenerator
{
    private const BASE_URL = 'https://api.cloudflare.com/client/v4';

    private const MAX_PROMPT_LENGTH = 2048;

    private const MAX_STEPS = 8;

    public function isConfigured(): bool
    {
        $config = $this->config();

        foreach (['account_id', 'api_token', 'model'] as $key) {
            if (! is_string($config[$key] ?? null) || trim((string) $config[$key]) === '') {
                return false;
            }
        }

        return true;
    }

    public function generate(ImageGenerationInput $input): GeneratedImage
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('The image provider is not configured on this server.');
        }

        $config = $this->config();
        $model = trim((string) $config['model']);
        $payload = [
            'prompt' => $this->promptForPayload($input->prompt),
            'steps' => $this->steps($config),
        ];
        $url = self::BASE_URL
            .'/accounts/'.rawurlencode(trim((string) $config['account_id']))
            .'/ai/run/'.ltrim($model, '/');

        try {
            $request = Http::withToken(trim((string) $config['api_token']))
                ->withHeaders(['User-Agent' => 'simedia/1.0'])
                ->acceptJson()
                ->connectTimeout($this->intConfig($config, 'connect_timeout', 10))
                ->timeout($this->intConfig($config, 'timeout', 60));

            $response = $request->asJson()->post($url, $payload);
        } catch (ConnectionException) {
            throw new ImageProviderUnavailableException('The image provider could not be reached.');
        }

        if ($response->status() === 429) {
            $body = strtolower($response->body());

            if (str_contains($body, 'daily free allocation') || str_contains($body, 'used up your daily')) {
                throw new ImageProviderQuotaExhaustedException('Cloudflare Workers AI daily free allocation is exhausted; upgrade the plan or use another account.');
            }

            throw new ImageProviderRateLimitedException(
                'The image provider rate limit was reached.',
                $this->retryAfterSeconds($response),
            );
        }

        if ($response->serverError()) {
            throw new ImageProviderUnavailableException(
                'The image provider is unavailable (HTTP '.$response->status().').',
                $this->retryAfterSeconds($response),
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'The image provider rejected the request (HTTP '.$response->status().').'
            );
        }

        $contents = $this->contentsFromResponse($response, $this->intConfig($config, 'max_bytes', 12_582_912));
        $sizeInfo = @getimagesizefromstring($contents);

        if (! is_array($sizeInfo) || ! isset($sizeInfo[0], $sizeInfo[1], $sizeInfo['mime'])) {
            throw new RuntimeException('The image provider returned an invalid image.');
        }

        /** @var int $width */
        $width = $sizeInfo[0];
        /** @var int $height */
        $height = $sizeInfo[1];
        /** @var string $mime */
        $mime = $sizeInfo['mime'];

        if ($width < 1 || $height < 1 || ! str_starts_with($mime, 'image/')) {
            throw new RuntimeException('The image provider returned an invalid image.');
        }

        return new GeneratedImage(
            contents: $contents,
            mime: $mime,
            width: $width,
            height: $height,
            provider: 'cloudflare',
            model: $model,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        $config = config('services.image_generation.cloudflare');

        return is_array($config) ? $config : [];
    }

    /**
     * Provider directives from an older prompt format must not reach Flux as literal text.
     */
    private function promptForPayload(string $prompt): string
    {
        $prompt = (string) preg_replace('/(?:^|\s)--(?:style|ar|v|q)(?:\s+|=)[^\s]+/i', ' ', $prompt);
        $prompt = trim((string) preg_replace('/[ \t]+/', ' ', $prompt));

        if ($prompt === '') {
            throw new RuntimeException('The image prompt is empty.');
        }

        return Str::limit($prompt, self::MAX_PROMPT_LENGTH, '');
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function steps(array $config): int
    {
        return max(1, min(self::MAX_STEPS, $this->intConfig($config, 'steps', 4)));
    }

    private function contentsFromResponse(Response $response, int $maxBytes): string
    {
        $maxBytes = max(1, $maxBytes);
        $contentType = strtolower((string) $response->header('Content-Type'));

        if (str_starts_with($contentType, 'image/')) {
            return $this->assertImageSize($response->body(), $maxBytes);
        }

        /** @var mixed $json */
        $json = $response->json();

        if (! is_array($json)) {
            throw new RuntimeException('The image provider response could not be read.');
        }

        if (array_key_exists('success', $json) && $json['success'] !== true) {
            throw new RuntimeException('The image provider rejected the request.');
        }

        $encoded = null;

        if (is_array($json['result'] ?? null)) {
            $encoded = $json['result']['image'] ?? null;
        }

        if (! is_string($encoded) || $encoded === '') {
            $encoded = $json['image'] ?? null;
        }

        if (! is_string($encoded) || $encoded === '') {
            throw new RuntimeException('The image provider returned no image data.');
        }

        return $this->decodeBase64($encoded, $maxBytes);
    }

    private function decodeBase64(string $encoded, int $maxBytes): string
    {
        if (str_starts_with($encoded, 'data:')) {
            $comma = strpos($encoded, ',');

            if ($comma === false) {
                throw new RuntimeException('The image data is invalid.');
            }

            $encoded = substr($encoded, $comma + 1);
        }

        $encoded = preg_replace('/\s+/', '', $encoded) ?? '';

        if ($encoded === '' || strlen($encoded) > (int) ceil($maxBytes * 4 / 3) + 8) {
            throw new RuntimeException('The returned image is too large.');
        }

        $decoded = base64_decode($encoded, true);

        if (! is_string($decoded) || $decoded === '') {
            throw new RuntimeException('The image data is invalid.');
        }

        return $this->assertImageSize($decoded, $maxBytes);
    }

    private function assertImageSize(string $contents, int $maxBytes): string
    {
        if ($contents === '') {
            throw new RuntimeException('The image provider returned an empty response.');
        }

        if (strlen($contents) > $maxBytes) {
            throw new RuntimeException('The returned image is too large.');
        }

        return $contents;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function intConfig(array $config, string $key, int $default): int
    {
        return is_numeric($config[$key] ?? null) ? (int) $config[$key] : $default;
    }

    private function retryAfterSeconds(Response $response): ?int
    {
        $retryAfter = $response->header('Retry-After');

        return is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null;
    }
}
