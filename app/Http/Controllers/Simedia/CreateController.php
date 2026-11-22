<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Http\Resources\Api\V1\InstagramPostResource;
use App\Http\Resources\Api\V1\NewsItemResource;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\NewsItem;
use App\Models\Template;
use App\Services\Templates\DefaultTemplateSeeder;
use App\Support\Provinces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The data the Create flow needs when it opens over whatever page the operator is on.
 *
 * This is a JSON read, not an Inertia page: the flow can be opened from any module, and none of
 * those pages should carry the accounts, feeds, and scraped posts for a dialog they may never show.
 */
class CreateController extends Controller
{
    public function data(Request $request, DefaultTemplateSeeder $seeder): JsonResponse
    {
        $seeder->ensureSeededFor($request->user());

        $accounts = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'connected')
            ->orderBy('id')
            ->get();

        // Reference posts follow the accounts' provinces: the picker shows what the last refresh
        // stored, and the Apify call happens only when the operator presses Refresh.
        $provinces = $accounts->pluck('location')->filter()->unique()->values()->all();
        $locationIds = collect(Provinces::all())->whereIn('name', $provinces)->pluck('id')->all();
        $national = NewsItem::query()
            ->where('scope', 'national')
            ->orderByDesc('published_at')
            ->limit(20)
            ->get();
        $local = $locationIds === []
            ? collect()
            : NewsItem::query()
                ->where('scope', 'local')
                ->whereIn('location_id', $locationIds)
                ->orderByDesc('published_at')
                ->get()
                ->groupBy('location_id')
                ->flatMap(fn ($items) => $items->take(20));
        $news = $national->concat($local)->sortByDesc('published_at')->values();

        $posts = InstagramPost::query()
            ->whereIn('location', $provinces)
            ->orderByDesc('likes')
            ->orderByDesc('published_at')
            ->get();

        return response()->json([
            'data' => [
                'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
                'news' => NewsItemResource::collection($news)->resolve(),
                'instagramPosts' => InstagramPostResource::collection($posts)->resolve(),
                'customTemplates' => TemplateResource::collection(
                    Template::query()->where('user_id', $request->user()->id)->orderBy('name')->get()
                )->resolve(),
            ],
        ]);
    }
}
