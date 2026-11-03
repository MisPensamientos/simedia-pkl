<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Content page.
 *
 * It receives the same three collections `buildPublicationGrid` has always taken, so the page keeps
 * composing its grid exactly as before — the grid is a view of this data, not a second model.
 *
 * A content with no ready marker is a seed, not an operator draft, and is left out unless it is
 * already published; otherwise the AI's unfinished work would show up as something to finish.
 */
class ContentController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

        $contents = Content::query()
            ->where('user_id', $userId)
            ->where(function ($query): void {
                $query->where('status', 'Published')
                    ->orWhereNotNull('draft_ready_at');
            })
            ->with(['versions', 'targets'])
            ->orderByDesc('created_at')
            ->get();

        $publications = Schedule::query()
            ->where('user_id', $userId)
            ->with(['latestAttempt'])
            ->orderByDesc('created_at')
            ->get();

        $accounts = InstagramAccount::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();

        return Inertia::render('content', [
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            // The page's date windows anchor to the server's "today" in WITA, so a range means the
            // same thing here as on Analytics.
            'lastDay' => now('Asia/Makassar')->toDateString(),
        ]);
    }
}
