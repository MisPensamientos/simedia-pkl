<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Validation\ValidationException;

/**
 * What a draft must contain before it can be marked ready.
 *
 * A ready draft has to be resumable: media in place and text filled. Messages are English because
 * they reach the interface through the API error envelope.
 */
class ContentDraftReadiness
{
    public function isReady(Content $content): bool
    {
        return $this->problems($content) === [];
    }

    /**
     * @throws ValidationException
     */
    public function assertReady(Content $content): void
    {
        $problems = $this->problems($content);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return array<string, string>
     */
    public function problems(Content $content): array
    {
        $problems = [];

        if (trim((string) $content->title) === '') {
            $problems['title'] = 'A title is required to save a draft.';
        }

        $version = $content->selectedVersion;

        if ($version === null) {
            $problems['version_id'] = 'This content has no text version yet.';

            return $problems;
        }

        $this->assertText($version->headline, 'headline', 'A headline is required to save a draft.', $problems);
        $this->assertText($version->caption, 'caption', 'A caption is required to save a draft.', $problems);

        return match ($content->content_type) {
            ContentType::SingleImage => $this->singleImageProblems($content, $problems),
            ContentType::Carousel => $this->carouselProblems($version->slide_media_urls, $version->slide_bodies, $version->slide_headlines, $problems),
            ContentType::Reels => $this->reelsProblems($content, $version, $problems),
        };
    }

    /**
     * A reel has one video. The template cover is rendered later, so readiness only checks the
     * source video that the operator uploads.
     *
     * @param  array<int, mixed>|null  $mediaUrls
     * @param  array<string, string>  $problems
     * @return array<string, string>
     */
    private function reelsProblems(Content $content, ContentVersion $version, array $problems): array
    {
        $mediaUrls = $version->slide_media_urls;
        if (! $this->isHttpsUrl($content->media_url)) {
            $problems['media_url'] = 'A reel needs its video before it can be saved as a draft.';
        }

        if (! is_array($mediaUrls) || count($mediaUrls) !== 1 || ! $this->isHttpsUrl($mediaUrls[0] ?? null)) {
            $problems['slide_media_urls'] = 'A reel needs exactly one video.';
        }

        $overlay = is_array($version->slide_template_overlays)
            ? ($version->slide_template_overlays[0] ?? null)
            : null;

        if (! $this->isHttpsUrl($overlay)) {
            $problems['slide_template_overlays'] = 'A reel needs its rendered template overlay.';
        }

        return $problems;
    }

    /**
     * @param  array<string, string>  $problems
     * @return array<string, string>
     */
    private function singleImageProblems(Content $content, array $problems): array
    {
        if (! $this->isHttpsUrl($content->media_url)) {
            $problems['media_url'] = 'A single image needs its media before it can be saved as a draft.';
        }

        return $problems;
    }

    /**
     * @param  array<int, mixed>|null  $mediaUrls
     * @param  array<int, mixed>|null  $bodies
     * @param  array<int, mixed>|null  $headlines
     * @param  array<string, string>  $problems
     * @return array<string, string>
     */
    private function carouselProblems(?array $mediaUrls, ?array $bodies, ?array $headlines, array $problems): array
    {
        $mediaCount = is_array($mediaUrls) ? count($mediaUrls) : 0;

        if ($mediaCount < 2 || $mediaCount > 5) {
            $problems['slide_media_urls'] = 'A carousel needs two to five slide images.';

            return $problems;
        }

        foreach ($mediaUrls as $index => $url) {
            if (! $this->isHttpsUrl($url)) {
                $problems["slide_media_urls.{$index}"] = 'Every carousel slide needs its media.';
            }
        }

        if (! is_array($bodies) || count($bodies) !== $mediaCount) {
            $problems['slide_bodies'] = 'Every carousel slide needs its body text.';

            return $problems;
        }

        // Index 0 is the cover (which may have no body); the last index is the CTA.
        for ($index = 1; $index < $mediaCount; $index++) {
            $this->assertText($bodies[$index] ?? null, "slide_bodies.{$index}", 'Every slide needs its body text.', $problems);
        }

        if (! is_array($headlines)) {
            $problems['slide_headlines'] = 'Every slide needs its headline.';

            return $problems;
        }

        // The CTA has no headline; the cover may reuse the content headline.
        for ($index = 1; $index < $mediaCount - 1; $index++) {
            $this->assertText($headlines[$index] ?? null, "slide_headlines.{$index}", 'Every slide needs its headline.', $problems);
        }

        return $problems;
    }

    /**
     * @param  array<string, string>  $problems
     */
    private function assertText(mixed $value, string $field, string $message, array &$problems): void
    {
        if (! is_string($value) || trim($value) === '') {
            $problems[$field] = $message;
        }
    }

    /**
     * Accept an absolute https URL or a safe local `/storage/` asset path (matching
     * `StoreContentRequest::mediaUrlRules`). Anything else — `javascript:`, `file://`, path
     * traversal — is refused.
     */
    private function isHttpsUrl(mixed $value): bool
    {
        if (! is_string($value) || trim($value) === '') {
            return false;
        }

        $url = trim($value);

        if (str_starts_with($url, '/storage/') && ! str_contains($url, '..')) {
            return true;
        }

        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
