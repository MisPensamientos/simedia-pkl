<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountRowResource;
use App\Http\Resources\Api\V1\ContentResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Services\Content\UserWorkspaceQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Dashboard.
 *
 * It composes its summary from one snapshot of the same grid the Content page builds, so the two
 * pages can never disagree about what is published. `accountRows` is the table shape the account
 * count reads; `accounts` is the publication shape the tiles resolve handles from.
 */
class DashboardController extends Controller
{
    public function index(Request $request, UserWorkspaceQuery $workspace): Response
    {
        $userId = $request->user()->id;

        $contents = $workspace->contents($userId, readyOrPublishedOnly: true);
        $publications = $workspace->publications($userId);
        $accounts = $workspace->accounts($userId);

        return Inertia::render('dashboard', [
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'accountRows' => AccountRowResource::collection($accounts)->resolve(),
            // The activity bar plots the last two weeks up to the server's "today" in WITA.
            'lastDay' => now('Asia/Makassar')->toDateString(),
        ]);
    }
}
