<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Enums\VersionSource;
use App\Events\BatchSiblingContentUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreContentRequest;
use App\Http\Requests\Api\V1\StoreScheduleRequest;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Services\Cache\SimediaCache;
use App\Services\Content\ContentDraftReadiness;
use App\Services\Publishing\PublicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Content mutations from the Content page.
 *
 * Reads do not live here: the page receives them as props. Only the actions a reader can take —
 * save a draft, delete a draft, publish selected drafts — arrive as requests.
 */
class ContentController extends Controller
{
    public function __construct(
        private readonly ContentDraftReadiness $draftReadiness,
        private readonly PublicationService $publications,
        private readonly SimediaCache $cache,
    ) {}

    /**
     * Save the wizard's draft with its first text version and its targets.
     *
     * Ownership and status are set here, never taken from the payload. The first version is always
     * the operator's, because an AI version is created later from a content that already exists.
     */
    public function store(StoreContentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $content = DB::transaction(function () use ($request, $validated): Content {
            // Ownership is server-owned and therefore not fillable; it is set here, never from input.
            $content = new Content;
            $content->forceFill([
                'user_id' => $request->user()->id,
                'title' => $validated['title'],
                'content_type' => $validated['content_type'],
                'aspect' => $validated['aspect'] ?? '4/5',
                'status' => ContentStatus::Draft,
                'media_url' => $validated['media_url'] ?? null,
                'news_source' => $validated['news_source'] ?? null,
                'news_url' => $validated['news_url'] ?? null,
                'text_style' => $validated['text_style'] ?? null,
                'image_style' => $validated['image_style'] ?? null,
            ])->save();

            $version = $content->versions()->create($this->versionPayload($validated));

            foreach ($validated['targets'] ?? [] as $target) {
                $content->targets()->create([
                    'instagram_account_id' => $target['account_id'],
                    'template_id' => $target['template_id'] ?? null,
                    'media_urls' => $target['media_urls'] ?? null,
                    'rendered_media_urls' => $target['rendered_media_urls'] ?? null,
                    'rendered_fingerprint' => $target['rendered_fingerprint'] ?? null,
                    'rendered_video_urls' => $target['rendered_video_urls'] ?? null,
                    'rendered_video_fingerprints' => $target['rendered_video_fingerprints'] ?? null,
                ]);
            }

            // The selected version is server-owned: it points at the version just created.
            $content->forceFill(['selected_version_id' => $version->id])->save();

            // Inside the transaction: a draft that fails the readiness check must not stay saved,
            // or the client is told it failed while the row already exists.
            if (($validated['draft_ready'] ?? false) === true) {
                $content->load(['selectedVersion']);
                $this->draftReadiness->assertReady($content);
                $content->forceFill(['draft_ready_at' => now()])->save();
            }

            return $content;
        });

        return response()->json([
            'data' => ContentResource::make($content->load(['versions', 'targets']))->resolve(),
        ], 201);
    }

    /**
     * Edit a draft the operator already saved.
     *
     * The wizard's save payload is the same shape it sends on create, so it is validated by the same
     * request. Every save writes a new User version and points the content at it: the AI version the
     * draft started from stays as history, exactly as `narvia-v1` keeps its AI candidates.
     */
    /** Store browser-rendered slides after a batch; the publisher refuses unrendered drafts. */
    public function updateRenderedMedia(Request $request, Content $content, ContentDraftReadiness $readiness): JsonResponse
    {
        abort_unless($content->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'rendered_media_urls' => ['required', 'array', 'min:1', 'max:10'],
            'rendered_media_urls.*' => ['string', 'starts_with:https://', 'url', 'max:2048'],
        ]);

        $target = $content->targets()->first();

        if ($target === null) {
            return response()->json(['message' => 'This content has no target account.'], 422);
        }

        $target->forceFill(['rendered_media_urls' => array_values($validated['rendered_media_urls'])])->save();
        $content->load('selectedVersion');

        $ready = $readiness->isReady($content);

        if ($ready && $content->draft_ready_at === null) {
            $content->forceFill(['draft_ready_at' => now()])->save();
        }

        return response()->json(['data' => [
            'rendered_media_urls' => $target->rendered_media_urls,
            'draft_ready' => $ready,
        ]]);
    }

    public function update(StoreContentRequest $request, Content $content): JsonResponse
    {
        abort_unless($content->status === ContentStatus::Draft, 409, 'Only a draft can be edited.');

        $validated = $request->validated();

        $savedVersion = null;

        DB::transaction(function () use ($content, $validated, &$savedVersion): void {
            $content->forceFill([
                'title' => $validated['title'],
                'content_type' => $validated['content_type'],
                'aspect' => $validated['aspect'] ?? $content->aspect->value,
                'media_url' => $validated['media_url'] ?? null,
                // An absent key means "not managed by this edit"; only an explicit null clears it.
                'news_source' => array_key_exists('news_source', $validated) ? $validated['news_source'] : $content->news_source,
                'news_url' => array_key_exists('news_url', $validated) ? $validated['news_url'] : $content->news_url,
                'text_style' => $validated['text_style'] ?? null,
                'image_style' => $validated['image_style'] ?? null,
            ])->save();

            $payload = $this->versionPayload($validated);
            $payload['label'] = 'Versi User #'.($content->versions()->where('source', VersionSource::User)->count() + 1);

            $version = $content->versions()->create($payload);
            $savedVersion = $version;

            foreach ($validated['targets'] ?? [] as $target) {
                $updates = [
                    'template_id' => $target['template_id'] ?? null,
                    'media_urls' => $target['media_urls'] ?? null,
                ];

                // A draft save omits this key so the previous render survives; only an action that
                // actually rendered fresh slides may replace it.
                if (array_key_exists('rendered_media_urls', $target)) {
                    $updates['rendered_media_urls'] = $target['rendered_media_urls'];
                    $updates['rendered_fingerprint'] = array_key_exists('rendered_fingerprint', $target)
                        ? $target['rendered_fingerprint']
                        : null;
                    $updates['rendered_video_url'] = null;
                    $updates['rendered_video_fingerprint'] = null;
                }

                foreach (['rendered_video_urls', 'rendered_video_fingerprints'] as $field) {
                    if (array_key_exists($field, $target)) {
                        $updates[$field] = $target[$field];
                    }
                }

                $content->targets()->updateOrCreate(
                    ['instagram_account_id' => $target['account_id']],
                    $updates
                );
            }

            $content->forceFill(['selected_version_id' => $version->id])->save();

            // Inside the transaction, so a rejected edit leaves the previous text selected.
            if (($validated['draft_ready'] ?? false) === true) {
                $content->load(['selectedVersion']);
                $this->draftReadiness->assertReady($content);
                $content->forceFill(['draft_ready_at' => now()])->save();
            }
        });

        $syncedSiblings = 0;

        if (($validated['sync_batch_siblings'] ?? false) === true
            && $content->batch_id !== null
            && $savedVersion !== null) {
            $event = new BatchSiblingContentUpdated($content->refresh(), $savedVersion);
            event($event);
            $syncedSiblings = $event->syncedCount;
        }

        return response()->json([
            'data' => ContentResource::make($content->load(['versions', 'targets']))->resolve(),
            'meta' => [
                'synced_siblings_count' => $syncedSiblings,
            ],
        ]);
    }

    /**
     * Build the first version from the payload.
     *
     * A key that is absent means the element is not managed; a key that is present — including an
     * empty string — is an explicit statement about its value.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function versionPayload(array $validated): array
    {
        $payload = [
            'label' => 'Versi User #1',
            'source' => VersionSource::User,
            'headline' => $validated['headline'],
            'caption' => $validated['caption'],
            'hashtags' => $validated['hashtags'],
            'user_edited' => true,
        ];

        foreach (['supporting_text', 'cover_category', 'show_category', 'cover_handle', 'photo_credit', 'show_source', 'slide_show_source', 'slide_sources', 'credit_in_caption', 'slide_headlines', 'slide_bodies', 'slide_media_urls', 'slide_framings', 'slide_media_types', 'slide_clips', 'slide_audio', 'slide_covers', 'slide_cover_selected', 'slide_template_overlays', 'slide_template_enabled', 'slide_hidden_slots'] as $element) {
            if (array_key_exists($element, $validated)) {
                $payload[$element] = $element === 'slide_hidden_slots' && is_array($validated[$element])
                    ? array_map(
                        static fn (mixed $slots): array => is_array($slots) ? array_values($slots) : [],
                        $validated[$element],
                    )
                    : $this->normalizeEmptySlots($validated[$element]);
            }
        }

        return $payload;
    }

    /**
     * Write empty slide slots back as empty strings.
     *
     * A seed sends `['', '', '']` and Laravel's `ConvertEmptyStringsToNull` turns each into null
     * before validation. Null and '' mean the same thing here, but only '' keeps the list the shape
     * the AI prompt and the wizard read, so the array is restored to strings on the way in.
     */
    protected function normalizeEmptySlots(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return array_map(
            static fn (mixed $slot): mixed => $slot === null ? '' : $slot,
            $value,
        );
    }

    /**
     * Delete several drafts or published posts in one request.
     *
     * A selection is one action for the reader, so it is one call. Ids that are not the caller's
     * or are actively being published by a worker are skipped rather than failing the whole batch —
     * the response names what was actually removed.
     */
    public function destroyMany(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $userId = $request->user()->id;

        $deletable = Content::query()
            ->where('user_id', $userId)
            ->whereIn('id', $validated['ids'])
            ->whereDoesntHave('schedules', function ($query): void {
                $query->where('state', PublicationState::Submitting->value);
            })
            ->get(['id', 'status']);

        $deletedIds = $deletable->pluck('id')->all();
        $publishedDeleted = $deletable
            ->where('status', ContentStatus::Published)
            ->count();

        if ($deletedIds !== []) {
            DB::transaction(function () use ($deletedIds): void {
                Content::query()->whereIn('id', $deletedIds)->delete();
            });
            $this->cache->bumpSyncVersion((int) $userId);
        }

        return response()->json([
            'data' => [
                'deleted' => $deletedIds,
                'published_deleted' => $publishedDeleted,
            ],
        ]);
    }

    /**
     * Delete one draft or published post from Simedia.
     *
     * Content that is actively being published by a worker stays locked until the attempt settles.
     */
    public function destroy(Request $request, Content $content): JsonResponse
    {
        $publishing = $content->schedules()
            ->where('state', PublicationState::Submitting->value)
            ->exists();

        abort_if($publishing, 409);

        $id = $content->id;
        $wasPublished = $content->status === ContentStatus::Published;

        DB::transaction(function () use ($content): void {
            $content->delete();
        });
        $this->cache->bumpSyncVersion((int) $request->user()->id);

        return response()->json([
            'data' => [
                'id' => $id,
                'published_deleted' => $wasPublished ? 1 : 0,
            ],
        ]);
    }

    /**
     * Publish every listed draft now.
     *
     * The guard runs before anything is queued, so a draft that cannot go out — no connected
     * account, no media, no selected version — is reported instead of failing inside a worker. A
     * draft that passes gets a schedule and, once the job runs, becomes Published.
     */
    public function publish(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => 'integer',
        ]);

        $user = $request->user();

        $contents = Content::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $validated['ids'])
            ->where('status', ContentStatus::Draft->value)
            ->with(['targets', 'selectedVersion'])
            // Ascending so the response's `queued` order matches the row order created below.
            ->orderBy('id')
            ->get();

        // One transaction for the batch: a draft that cannot go out rolls back the schedules that
        // would have been created ahead of it, and the client learns the request failed as a whole.
        [$schedules, $queued] = DB::transaction(function () use ($user, $contents): array {
            $schedules = [];
            $queued = [];

            foreach ($contents as $content) {
                $account = $this->publishAccount($content);

                if ($account === null) {
                    throw ValidationException::withMessages([
                        'ids' => "Content {$content->id} has no connected target account.",
                    ]);
                }

                $schedules[] = $this->publications->create(
                    $user, $content, $account, PublicationService::MODE_MANUAL, dispatch: false,
                );
                $queued[] = $content->id;
            }

            return [$schedules, $queued];
        });

        // Dispatched only after the batch committed, so a request that fails queues nothing.
        foreach ($schedules as $schedule) {
            $this->publications->dispatchIfManual($schedule);
        }

        return response()->json([
            'data' => [
                'queued' => $queued,
                'skipped' => array_values(array_diff($validated['ids'], $queued)),
            ],
        ]);
    }

    /**
     * Schedule a draft instead of publishing it now.
     *
     * The wizard's last step offers both actions; this one stores the operator's chosen time and
     * leaves the content a draft until the queued job reports a real post.
     */
    public function schedule(StoreScheduleRequest $request, Content $content): JsonResponse
    {
        abort_unless($content->status === ContentStatus::Draft, 409, 'Only a draft can be scheduled.');

        $account = $this->publishAccount($content);

        if ($account === null) {
            throw ValidationException::withMessages([
                'instagram_account_id' => 'This content has no connected target account.',
            ]);
        }

        $schedule = $this->publications->create(
            $request->user(),
            $content,
            $account,
            PublicationService::MODE_AUTO,
            (string) $request->validated('scheduled_at'),
            false,
        );

        return response()->json([
            'data' => PublicationResource::make($schedule->load(['latestAttempt'])),
        ], 201);
    }

    /**
     * The account a publish goes to: the content's first connected target.
     */
    private function publishAccount(Content $content): ?InstagramAccount
    {
        $accountIds = $content->targets->pluck('instagram_account_id')->filter()->all();

        return InstagramAccount::query()
            ->whereIn('id', $accountIds)
            ->where('user_id', $content->user_id)
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->first();
    }

    /**
     * One content with every version, for the edit path that opens the wizard.
     */
    public function show(Content $content): ContentResource
    {
        return ContentResource::make($content->load(['versions', 'targets']));
    }

    /**
     * Pick which text version the content shows.
     *
     * The AI job writes a candidate and never selects it; choosing is the operator's act. A content
     * that is no longer a draft keeps the text it was published with.
     */
    public function selectVersion(Request $request, Content $content): ContentResource
    {
        abort_unless($content->status === ContentStatus::Draft, 409, 'Only a draft can change its text version.');

        $validated = $request->validate([
            'version_id' => ['required', 'integer'],
        ]);

        $version = $content->versions()->find($validated['version_id']);

        if ($version === null) {
            throw ValidationException::withMessages([
                'version_id' => 'That version does not belong to this content.',
            ]);
        }

        $content->forceFill(['selected_version_id' => $version->id])->save();

        return ContentResource::make($content->load(['versions', 'targets']));
    }
}
