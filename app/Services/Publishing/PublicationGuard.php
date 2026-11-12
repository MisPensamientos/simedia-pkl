<?php

namespace App\Services\Publishing;

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\InstagramAccount;
use Illuminate\Validation\ValidationException;

/**
 * The preflight every publication has to pass.
 *
 * Each check names the field it belongs to, so the operator learns what to fix rather than that
 * "something" is wrong. Ported from `narvia-v1/app/Services/Publishing/PublicationGuard.php`,
 * narrowed to the two formats this app offers.
 */
class PublicationGuard
{
    public const SUPPORTED_TYPES = [ContentType::SingleImage->value, ContentType::Carousel->value, ContentType::Reels->value];

    /**
     * The full set of rules for a new publication.
     */
    public function assertEligible(Content $content, InstagramAccount $account): void
    {
        $this->assertPublishableStatus($content, $account);
        $this->assertContentType($content);
        $this->assertAccountEligible($account);

        if ($this->targetFor($content, $account) !== null) {
            $this->assertTargetMedia($content, $account);
        } elseif ($content->targets()->exists()) {
            throw ValidationException::withMessages([
                'instagram_account_id' => 'This account is not a target of the content.',
            ]);
        } else {
            $this->assertMedia($content);
        }

        $this->assertSelectedVersion($content);
        $this->assertDraftReady($content);
    }

    public function targetFor(Content $content, InstagramAccount $account): ?ContentTarget
    {
        if ($content->relationLoaded('targets')) {
            return $content->targets->firstWhere('instagram_account_id', $account->id);
        }

        return $content->targets()->where('instagram_account_id', $account->id)->first();
    }

    /**
     * A draft can be published; so can a published post whose last attempt for this account failed
     * or was cancelled, which is how a retry is expressed.
     */
    public function assertPublishableStatus(Content $content, InstagramAccount $account): void
    {
        if ($content->status === ContentStatus::Draft) {
            return;
        }

        if ($content->status === ContentStatus::Published) {
            $existing = $content->schedules()->where('instagram_account_id', $account->id)->first();

            if ($existing !== null && in_array($existing->state, [PublicationState::Failed, PublicationState::Cancelled], true)) {
                return;
            }
        }

        throw ValidationException::withMessages([
            'content_id' => "A content with status {$content->status->value} cannot be published.",
        ]);
    }

    /**
     * The format rules without the account or status checks.
     */
    public function assertContentReady(Content $content): void
    {
        $this->assertContentType($content);
        $this->assertMedia($content);
        $this->assertSelectedVersion($content);
        $this->assertDraftReady($content);
    }

    public function assertAccountEligible(InstagramAccount $account): void
    {
        if (! $account->isConnected() || $account->isSuperseded()) {
            throw ValidationException::withMessages([
                'instagram_account_id' => 'The Instagram account must be connected and active.',
            ]);
        }

        if ((string) $account->connected_account_id === '') {
            throw ValidationException::withMessages([
                'instagram_account_id' => 'The Instagram account has no connected account reference yet.',
            ]);
        }
    }

    private function assertContentType(Content $content): void
    {
        if (! in_array($content->content_type->value, self::SUPPORTED_TYPES, true)) {
            throw ValidationException::withMessages([
                'content_id' => "Publishing the {$content->content_type->value} format is not supported.",
            ]);
        }
    }

    private function assertDraftReady(Content $content): void
    {
        if ($content->status === ContentStatus::Draft && $content->draft_ready_at === null) {
            throw ValidationException::withMessages([
                'content_id' => 'The draft is not ready to publish. Save the draft first.',
            ]);
        }
    }

    private function assertMedia(Content $content): void
    {
        if (! is_string($content->media_url) || ! str_starts_with($content->media_url, 'https://')) {
            throw ValidationException::withMessages([
                'content_id' => 'The content needs a public HTTPS media_url to publish to Instagram.',
            ]);
        }
    }

    private function assertTargetMedia(Content $content, InstagramAccount $account): void
    {
        $target = $this->targetFor($content, $account);

        // The rendered slides are what a follower sees; the photographs are only the edit surface.
        // A draft saved before rendering existed has none, and publishing it would put a bare
        // picture on Instagram, where this system can never take it down again. Refused here, at
        // the request that starts the publication, so the operator reads the reason before anything
        // is queued.
        $rendered = is_array($target?->rendered_media_urls) ? $target->rendered_media_urls : [];
        $rendered = array_values(array_filter(
            $rendered,
            fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://')
        ));

        if ($rendered === []) {
            throw ValidationException::withMessages([
                'content_id' => 'This draft has no rendered slide, so its template would not appear. Open it in the wizard and save it again, then publish.',
            ]);
        }

        $urls = is_array($target?->media_urls) ? $target->media_urls : [];
        $urls = array_values(array_filter($urls, fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://')));
        $count = count($urls);

        if ($content->content_type === ContentType::Reels) {
            if ($count !== 1) {
                throw ValidationException::withMessages([
                    'content_id' => 'A Reel needs exactly one video per target account.',
                ]);
            }

            if (count($rendered) !== 1) {
                throw ValidationException::withMessages([
                    'content_id' => 'A Reel needs exactly one rendered cover per target account.',
                ]);
            }

            return;
        }

        if ($content->content_type === ContentType::Carousel) {
            if ($count < 2 || $count > 5) {
                throw ValidationException::withMessages([
                    'content_id' => 'A carousel needs two to five final assets per target account.',
                ]);
            }

            return;
        }

        if ($count !== 1) {
            throw ValidationException::withMessages([
                'content_id' => 'A Single Image needs exactly one final asset per target account.',
            ]);
        }
    }

    private function assertSelectedVersion(Content $content): void
    {
        if ($content->selectedVersion === null && $content->selected_version_id === null) {
            throw ValidationException::withMessages([
                'content_id' => 'The content has no selected text version.',
            ]);
        }
    }
}
