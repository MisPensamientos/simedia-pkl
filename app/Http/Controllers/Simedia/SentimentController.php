<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\SentimentPostResource;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The sentiment history for the signed-in operator.
 *
 * Rows are only created by an explicit paste-and-scrape call; opening the page never spends a
 * provider call.
 */
class SentimentController extends Controller
{
    private const POSTS = 40;

    public function index(Request $request): Response
    {
        $userId = (int) $request->user()->id;

        $posts = SentimentPost::query()
            ->where('user_id', $userId)
            ->with([
                'contraContent.versions', 'contraContent.targets',
                'proContent.versions', 'proContent.targets',
            ])
            ->orderByDesc('synced_at')
            ->limit(self::POSTS)
            ->get();

        $accounts = InstagramAccount::query()
            ->where('user_id', $userId)
            ->where('status', 'connected')
            ->whereNull('superseded_at')
            ->orderBy('id')
            ->get();

        return Inertia::render('sentiment', [
            'posts' => SentimentPostResource::collection($posts)->resolve(),
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
        ]);
    }
}
