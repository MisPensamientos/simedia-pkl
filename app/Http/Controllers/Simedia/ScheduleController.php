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
 * The Schedule page.
 *
 * Three collections, the same ones Content composes its grid from: the calendar needs the drafts
 * that can be dragged and the publications that are already placed. `lastDay` anchors the week to
 * the server's "today" in WITA, so a week means the same thing here as on Dashboard.
 */
class ScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

        $contents = Content::query()
            ->where('user_id', $userId)
            ->with(['versions', 'targets'])
            ->orderByDesc('created_at')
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

        return Inertia::render('schedule', [
            'contents' => ContentResource::collection($contents)->resolve(),
            'publications' => PublicationResource::collection($publications)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'lastDay' => now('Asia/Makassar')->toDateString(),
        ]);
    }
}
