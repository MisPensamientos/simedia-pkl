<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Models\Content;
use App\Models\Schedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Content mutations from the Content page.
 *
 * Reads do not live here: the page receives them as props. Only the actions a reader can take —
 * delete a draft, publish selected drafts — arrive as requests.
 */
class ContentController extends Controller
{
    /**
     * Delete several drafts in one request.
     *
     * A selection is one action for the reader, so it is one call. Ids that are not the caller's,
     * are not drafts, or are locked by a live publication are skipped rather than failing the whole
     * batch — the response names what was actually removed.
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
            ->where('status', ContentStatus::Draft->value)
            ->whereDoesntHave('schedules', function ($query): void {
                $query->where('state', '!=', PublicationState::Failed->value);
            })
            ->pluck('id')
            ->all();

        if ($deletable !== []) {
            Content::query()->whereIn('id', $deletable)->delete();
        }

        return response()->json(['data' => ['deleted' => $deletable]]);
    }

    /**
     * Delete a draft.
     *
     * Published content is history and is never removable from here; a draft that already has a
     * live publication is locked for the same reason.
     */
    public function destroy(Request $request, Content $content): JsonResponse
    {
        abort_unless($content->status === ContentStatus::Draft, 409);

        $locked = $content->schedules()
            ->where('state', '!=', PublicationState::Failed->value)
            ->exists();

        abort_if($locked, 409);

        $id = $content->id;
        $content->delete();

        return response()->json(['data' => ['id' => $id]]);
    }

    /**
     * Queue every listed draft for publication.
     *
     * Nothing is sent to Instagram yet — that job is not part of this port — so the row is created
     * as `PENDING` and the content stays a draft until a real attempt succeeds. Marking it
     * `Published` here would make the grid claim a post exists that was never sent.
     */
    public function publish(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $userId = $request->user()->id;

        $contents = Content::query()
            ->where('user_id', $userId)
            ->whereIn('id', $validated['ids'])
            ->where('status', ContentStatus::Draft->value)
            ->get();

        $queued = [];

        foreach ($contents as $content) {
            $alreadyQueued = $content->schedules()
                ->whereIn('state', [PublicationState::Pending->value, PublicationState::Submitting->value])
                ->exists();

            if ($alreadyQueued) {
                continue;
            }

            $target = $content->targets()->first();

            Schedule::query()->create([
                'user_id' => $userId,
                'content_id' => $content->id,
                'instagram_account_id' => $target?->instagram_account_id,
                'state' => PublicationState::Pending,
                'mode' => 'now',
            ]);

            $queued[] = $content->id;
        }

        return response()->json([
            'data' => [
                'queued' => $queued,
                'skipped' => array_values(array_diff($validated['ids'], $queued)),
            ],
        ]);
    }

    /**
     * One content with every version, for the edit path that opens the wizard.
     */
    public function show(Content $content): ContentResource
    {
        return ContentResource::make($content->load(['versions', 'targets']));
    }
}
