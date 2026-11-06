<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\InstagramPostResource;
use App\Http\Resources\Api\V1\NewsItemResource;
use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\NewsItem;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Create page.
 *
 * It needs the accounts to publish from and the articles to start from. Templates and sample
 * Instagram posts are still client definitions: the server owns neither list, so sending them back
 * would only create a second source of truth.
 */
class CreateController extends Controller
{
    public function index(Request $request): Response
    {
        $accounts = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'connected')
            ->orderBy('id')
            ->get();

        $news = NewsItem::query()
            ->orderByDesc('published_at')
            ->limit(60)
            ->get();

        // Reference posts follow the accounts' provinces: the picker shows what the last refresh
        // stored, and the Apify call happens only when the operator presses Refresh.
        $provinces = $accounts->pluck('location')->filter()->unique()->values()->all();

        $posts = InstagramPost::query()
            ->whereIn('location', $provinces)
            ->orderByDesc('likes')
            ->orderByDesc('published_at')
            ->get();

        return Inertia::render('create', [
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
            'news' => NewsItemResource::collection($news)->resolve(),
            'instagramPosts' => InstagramPostResource::collection($posts)->resolve(),
        ]);
    }
}
