<?php

namespace App\Services\Publishing;

use App\Enums\ContentType;
use App\Exceptions\Publishing\ComposioException;
use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\Schedule;
use App\Services\Composio\ComposioClient;
use App\Services\Composio\ComposioUserIdResolver;
use App\Services\Video\VideoRenderer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends a schedule to Instagram through Composio.
 *
 * A container is created first and its id is stored on the attempt immediately, so a retry after a
 * timeout reuses it instead of posting twice. Ported from `narvia-v1`.
 */
class InstagramPublisher
{
    private const REEL_PUBLISH_WAIT_SECONDS = 300;

    private const IMAGE_PUBLISH_WAIT_SECONDS = 90;

    public function __construct(
        private readonly ComposioClient $client,
        private readonly ComposioUserIdResolver $userIds,
        private readonly PublicationGuard $guard,
        private readonly VideoRenderer $renderer,
    ) {}

    public function publish(Schedule $schedule): PublicationResult
    {
        $content = $schedule->content;
        $account = $schedule->instagramAccount;

        $this->guard->assertEligible($content, $account);

        $userId = $this->userIds->forUser($schedule->user);
        $connectedAccountId = (string) $account->connected_account_id;
        $caption = $this->caption($content);
        $isReel = $content->content_type === ContentType::Reels;
        $mediaUrls = [];
        $reelUrls = [];

        if ($isReel) {
            $reelUrls = $this->reelUrls($schedule);
            $this->assertMediaReachable($reelUrls);
        } else {
            $mediaUrls = $this->mediaUrls($schedule);

            if ($mediaUrls === []) {
                throw new ComposioException('The content has no target media to publish.');
            }

            $this->assertMediaReachable($mediaUrls);
        }

        $hasVideo = $isReel || ($content->content_type === ContentType::Carousel && $this->hasVideoSlide($schedule));
        $containerId = $schedule->latestAttempt?->external_container_id;

        if (! is_string($containerId) || $containerId === '') {
            if ($isReel) {
                $containerId = $this->createReelContainer($connectedAccountId, $userId, $reelUrls[0], $reelUrls[1], $caption);
            } elseif ($content->content_type === ContentType::Carousel) {
                $containerId = $hasVideo
                    ? $this->createMixedCarouselContainer($connectedAccountId, $userId, $schedule, $caption)
                    : $this->createCarouselContainer($connectedAccountId, $userId, $mediaUrls, $caption);
            } else {
                $containerId = $this->createContainer($connectedAccountId, $userId, $mediaUrls[0], $caption, $content);
            }

            $schedule->latestAttempt?->forceFill(['external_container_id' => $containerId])->save();
        }

        $published = $this->client->postIgUserMediaPublish(
            'me',
            $containerId,
            $connectedAccountId,
            $userId,
            maxWaitSeconds: $hasVideo ? self::REEL_PUBLISH_WAIT_SECONDS : self::IMAGE_PUBLISH_WAIT_SECONDS,
        );
        $postId = (string) ($published['data']['id'] ?? '');

        if ($postId === '') {
            throw new ComposioException('Composio returned no Instagram post id.');
        }

        return new PublicationResult(
            externalContainerId: $containerId,
            externalPostId: $postId,
            publicationUrl: $this->resolvePublicationUrl($content, $postId, $connectedAccountId, $userId),
            publishedAt: now(),
        );
    }

    /**
     * @return array<int, string>
     */
    private function mediaUrls(Schedule $schedule): array
    {
        $target = $schedule->content->targets
            ->firstWhere('instagram_account_id', $schedule->instagram_account_id);

        // The rendered slides are the post a follower sees: the template with its copy over the
        // photograph. The photographs are only the edit surface, so there is deliberately no
        // fallback to them: posting one puts a raw picture on Instagram that this system can never
        // take down again. A draft saved before rendering existed is caught here, with a reason the
        // operator can act on, instead of slipping out silently.
        $rendered = is_array($target?->rendered_media_urls) ? $target->rendered_media_urls : [];

        $urls = array_values(array_filter(
            $rendered,
            fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://')
        ));

        if ($urls === []) {
            throw new ComposioException(
                'This draft has no rendered slide, so its template would not appear. Open it in the wizard and save it again, then publish.',
            );
        }

        return $urls;
    }

    private function caption(Content $content): string
    {
        $version = $content->selectedVersion;

        if ($version === null) {
            return '';
        }

        $hashtags = is_array($version->hashtags) ? implode(' ', $version->hashtags) : '';

        return trim($version->caption."\n\n".$hashtags);
    }

    /**
     * The video and the rendered cover for one Reel.
     *
     * @return array{0: string, 1: string}
     */
    private function reelUrls(Schedule $schedule): array
    {
        $target = $schedule->content->targets
            ->firstWhere('instagram_account_id', $schedule->instagram_account_id);

        $video = array_values(array_filter(
            is_array($target?->media_urls) ? $target->media_urls : [],
            fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://'),
        ))[0] ?? null;

        $cover = array_values(array_filter(
            is_array($target?->rendered_media_urls) ? $target->rendered_media_urls : [],
            fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://'),
        ))[0] ?? null;

        if (! is_string($video) || ! is_string($cover)) {
            throw new ComposioException('A Reel needs one video and one rendered cover before it can publish.');
        }

        $version = $schedule->content->selectedVersion;
        $templateEnabled = ! is_array($version?->slide_template_enabled)
            || (($version->slide_template_enabled[0] ?? true) !== false);
        $overlay = is_array($version?->slide_template_overlays)
            ? ($version->slide_template_overlays[0] ?? null)
            : null;
        $clip = is_array($version?->slide_clips) && is_array($version->slide_clips[0] ?? null)
            ? $version->slide_clips[0]
            : null;
        $keepAudio = (bool) ($version?->slide_audio[0] ?? true);

        if (! $templateEnabled) {
            $overlay = null;
        } elseif (! is_string($overlay) || ! str_starts_with($overlay, 'https://')) {
            throw new ComposioException('This Reel has no template overlay, so it cannot be rendered. Save it in the wizard again.');
        }

        $aspect = $schedule->content->aspect->value;
        $fingerprint = hash('sha256', (string) json_encode([
            $video, $overlay, $clip, $keepAudio, $aspect, $templateEnabled,
        ]));
        $renderedVideo = $target?->rendered_video_url;

        if (! is_string($renderedVideo)
            || ! str_starts_with($renderedVideo, 'https://')
            || ! is_string($target?->rendered_video_fingerprint)
            || ! hash_equals($target->rendered_video_fingerprint, $fingerprint)) {
            $renderedVideo = $this->renderer->render(
                $video,
                $overlay,
                $clip,
                $keepAudio,
                $aspect,
            );

            if (! str_starts_with($renderedVideo, 'https://')) {
                throw new ComposioException('The rendered video is not a public HTTPS URL.');
            }

            $target?->forceFill([
                'rendered_video_url' => $renderedVideo,
                'rendered_video_fingerprint' => $fingerprint,
            ])->save();
        }

        return [$renderedVideo, $cover];
    }

    private function createReelContainer(
        string $connectedAccountId,
        string $userId,
        string $videoUrl,
        string $coverUrl,
        string $caption,
    ): string {
        $response = $this->client->postIgUserMedia('me', [
            'media_type' => 'REELS',
            'video_url' => $videoUrl,
            'cover_url' => $coverUrl,
            'caption' => $caption,
            'share_to_feed' => true,
        ], $connectedAccountId, $userId);

        $id = (string) ($response['data']['id'] ?? '');

        if ($id === '') {
            throw new ComposioException('Composio returned no Reels container id.');
        }

        return $id;
    }

    private function createContainer(string $connectedAccountId, string $userId, string $imageUrl, string $caption, Content $content): string
    {
        $params = $content->content_type === ContentType::SingleImage
            ? ['image_url' => $imageUrl, 'caption' => $caption]
            : ['image_url' => $imageUrl, 'caption' => $caption, 'media_type' => 'STORIES'];

        $response = $this->client->postIgUserMedia('me', $params, $connectedAccountId, $userId);
        $id = (string) ($response['data']['id'] ?? '');

        if ($id === '') {
            throw new ComposioException('Composio returned no container id.');
        }

        return $id;
    }

    /**
     * @param  array<int, string>  $mediaUrls
     */
    private function createCarouselContainer(string $connectedAccountId, string $userId, array $mediaUrls, string $caption): string
    {
        if (count($mediaUrls) < 2 || count($mediaUrls) > 10) {
            throw new ComposioException('A carousel needs between two and ten images.');
        }

        $response = $this->client->postIgUserCarousel('me', [
            'child_image_urls' => array_values($mediaUrls),
            'caption' => $caption,
        ], $connectedAccountId, $userId);

        $id = (string) ($response['data']['id'] ?? '');

        if ($id === '') {
            throw new ComposioException('Composio returned no carousel container id.');
        }

        return $id;
    }

    /** A carousel with any video slide needs ordered child containers, not child_image_urls. */
    private function hasVideoSlide(Schedule $schedule): bool
    {
        $version = $schedule->content->selectedVersion;
        $types = is_array($version?->slide_media_types) ? $version->slide_media_types : [];

        foreach ($types as $type) {
            if ($type === 'video') {
                return true;
            }
        }

        $target = $schedule->content->targets->firstWhere('instagram_account_id', $schedule->instagram_account_id);
        $urls = is_array($target?->media_urls) ? $target->media_urls : [];

        foreach ($urls as $url) {
            if (is_string($url) && preg_match('/\.(?:mp4|mov|webm)(?:[?#]|$)/i', $url) === 1) {
                return true;
            }
        }

        return false;
    }

    private function createMixedCarouselContainer(
        string $connectedAccountId,
        string $userId,
        Schedule $schedule,
        string $caption,
    ): string {
        $target = $schedule->content->targets->firstWhere('instagram_account_id', $schedule->instagram_account_id);
        $version = $schedule->content->selectedVersion;

        if (! $target instanceof ContentTarget || $version === null) {
            throw new ComposioException('The mixed carousel has no target or text version.');
        }

        $media = is_array($target->media_urls) ? array_values($target->media_urls) : [];
        $rendered = is_array($target->rendered_media_urls) ? array_values($target->rendered_media_urls) : [];
        $types = is_array($version->slide_media_types) ? array_values($version->slide_media_types) : [];
        $overlays = is_array($version->slide_template_overlays) ? array_values($version->slide_template_overlays) : [];
        $clips = is_array($version->slide_clips) ? array_values($version->slide_clips) : [];
        $audio = is_array($version->slide_audio) ? array_values($version->slide_audio) : [];
        $count = max(count($media), count($rendered));

        if ($count < 2 || $count > 10) {
            throw new ComposioException('A carousel needs between two and ten slides.');
        }

        $templateEnabledList = is_array($version->slide_template_enabled) ? array_values($version->slide_template_enabled) : [];
        $videoUrls = array_pad(is_array($target->rendered_video_urls) ? array_values($target->rendered_video_urls) : [], $count, null);
        $videoFingerprints = array_pad(is_array($target->rendered_video_fingerprints) ? array_values($target->rendered_video_fingerprints) : [], $count, null);
        $children = [];

        foreach (range(0, $count - 1) as $index) {
            $type = ($types[$index] ?? null) === 'video'
                || (is_string($media[$index] ?? null) && preg_match('/\.(?:mp4|mov|webm)(?:[?#]|$)/i', $media[$index]) === 1)
                ? 'video'
                : 'image';

            if ($type === 'video') {
                $source = $media[$index] ?? null;
                $overlay = $overlays[$index] ?? null;
                $templateEnabled = ($templateEnabledList[$index] ?? true) !== false;
                $clip = is_array($clips[$index] ?? null) ? $clips[$index] : null;
                $keepAudio = (bool) ($audio[$index] ?? true);

                if (! is_string($source) || ! str_starts_with($source, 'https://')) {
                    throw new ComposioException("Slide {$index} needs a video URL.");
                }

                if ($templateEnabled && (! is_string($overlay) || ! str_starts_with($overlay, 'https://'))) {
                    throw new ComposioException("Slide {$index} needs a video and template overlay.");
                }

                if (! $templateEnabled) {
                    $overlay = null;
                }

                $fingerprint = hash('sha256', (string) json_encode([
                    $source, $overlay, $clip, $keepAudio, $schedule->content->aspect->value, $templateEnabled,
                ]));
                $renderedVideo = $videoUrls[$index] ?? null;

                if (! is_string($renderedVideo)
                    || ! str_starts_with($renderedVideo, 'https://')
                    || ! is_string($videoFingerprints[$index] ?? null)
                    || ! hash_equals($videoFingerprints[$index], $fingerprint)) {
                    $renderedVideo = $this->renderer->render(
                        $source,
                        $overlay,
                        $clip,
                        $keepAudio,
                        $schedule->content->aspect->value,
                    );
                }

                if (! is_string($renderedVideo) || ! str_starts_with($renderedVideo, 'https://')) {
                    throw new ComposioException('A rendered carousel video is not a public HTTPS URL.');
                }

                $videoUrls[$index] = $renderedVideo;
                $videoFingerprints[$index] = $fingerprint;

                $child = $this->client->postIgUserMedia('me', [
                    'is_carousel_item' => true,
                    'media_type' => 'VIDEO',
                    'video_url' => $renderedVideo,
                ], $connectedAccountId, $userId);
            } else {
                $image = $rendered[$index] ?? null;

                if (! is_string($image) || ! str_starts_with($image, 'https://')) {
                    throw new ComposioException("Slide {$index} has no rendered image.");
                }

                $child = $this->client->postIgUserMedia('me', [
                    'is_carousel_item' => true,
                    'image_url' => $image,
                ], $connectedAccountId, $userId);
            }

            $childId = (string) ($child['data']['id'] ?? '');

            if ($childId === '') {
                throw new ComposioException("Composio returned no child container for slide {$index}.");
            }

            $this->waitForChild($childId, $connectedAccountId, $userId);
            $children[] = $childId;
        }

        $target->forceFill([
            'rendered_video_urls' => $videoUrls,
            'rendered_video_fingerprints' => $videoFingerprints,
        ])->save();

        $response = $this->client->postIgUserCarousel('me', [
            'children' => $children,
            'caption' => $caption,
        ], $connectedAccountId, $userId);
        $id = (string) ($response['data']['id'] ?? '');

        if ($id === '') {
            throw new ComposioException('Composio returned no carousel container id.');
        }

        return $id;
    }

    private function waitForChild(string $childId, string $connectedAccountId, string $userId): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $status = $this->client->getPostStatus($childId, $connectedAccountId, $userId);
            $code = strtoupper((string) (data_get($status, 'data.status_code') ?? data_get($status, 'status_code') ?? ''));

            if ($code === 'FINISHED') {
                return;
            }

            if ($code === 'ERROR' || $code === 'FAILED') {
                throw new ComposioException("Instagram could not process child container {$childId}.");
            }

            sleep(3);
        }

        throw new ComposioException("Child container {$childId} did not finish processing.");
    }

    /**
     * The public URL for the post, when the provider reports one.
     */
    private function resolvePublicationUrl(Content $content, string $postId, string $connectedAccountId, string $userId): ?string
    {
        if (! in_array($content->content_type, [ContentType::SingleImage, ContentType::Carousel, ContentType::Reels], true)) {
            return null;
        }

        try {
            $media = $this->client->getIgMedia($postId, $connectedAccountId, $userId);
        } catch (\Throwable $exception) {
            // The post exists; only its permalink is missing, and a backfill can add it later.
            Log::warning('Could not read the Instagram permalink', [
                'post_id' => $postId,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        $permalink = $media['data']['permalink'] ?? null;

        return is_string($permalink) && str_starts_with($permalink, 'https://') ? $permalink : null;
    }

    /**
     * The provider downloads media from these URLs, so a URL that is not reachable would fail there
     * instead of here. Only URLs this app stored are probed; a publisher CDN is trusted as-is.
     *
     * @param  array<int, string>  $mediaUrls
     */
    private function assertMediaReachable(array $mediaUrls): void
    {
        foreach ($mediaUrls as $url) {
            $path = parse_url($url, PHP_URL_PATH);

            if (! is_string($path) || ! str_starts_with($path, '/storage/media/')) {
                continue;
            }

            if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
                throw new RuntimeException("Public media must use HTTPS: {$url}");
            }

            try {
                $response = Http::timeout(10)
                    ->withHeaders(['Accept' => 'image/*,video/*,*/*;q=0.8'])
                    ->head($url);

                if ($response->status() === 405) {
                    $response = Http::timeout(10)
                        ->withHeaders(['Accept' => 'image/*,video/*,*/*;q=0.8'])
                        ->get($url);
                }
            } catch (\Throwable $exception) {
                throw new RuntimeException("Public media could not be reached: {$url} ({$exception->getMessage()})", 0, $exception);
            }

            if (! $response->successful()) {
                throw new RuntimeException("Public media answered HTTP {$response->status()}: {$url}");
            }

            $contentType = strtolower((string) $response->header('Content-Type'));

            if ($contentType !== ''
                && ! str_starts_with($contentType, 'image/')
                && ! str_starts_with($contentType, 'video/')) {
                throw new RuntimeException("Public media is not an image or video ({$contentType}): {$url}");
            }
        }
    }
}
