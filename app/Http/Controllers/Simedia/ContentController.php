<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\Template;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Content page.
 *
 * It receives the same three collections `buildPublicationGrid` has always taken, so the page keeps
 * composing its grid exactly as before — the grid is a view of this data, not a second model.
 *
 * Every draft is listed, finished or not. They used to be filtered to `draft_ready_at`, which hid
 * the AI flow's seed rows and any draft the operator had left half-written — the page that exists
 * to finish them was the one place they could not be found. `draft_ready_at` says a draft is
 * complete, not that it exists.
 */
class ContentController extends Controller
{
    public function index(Request $request, DefaultTemplateSeeder $seeder): Response
    {
        $seeder->ensureSeededFor($request->user());
        $userId = $request->user()->id;

        $contents = Content::query()
            ->where('user_id', $userId)
            ->with(['versions', 'targets'])
            ->orderByDesc('created_at')
            // Two rows created in the same second have no order otherwise, and the grid would
            // reshuffle between page loads.
            ->orderByDesc('id')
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
            'customTemplates' => TemplateResource::collection(
                Template::query()->where('user_id', $userId)->orderBy('name')->get()
            )->resolve(),
        ]);
    }
}
