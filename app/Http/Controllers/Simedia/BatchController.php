<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\NewsItem;
use App\Services\Cache\SimediaCache;
use App\Services\Instagram\InstagramPostFeedQuery;
use App\Services\News\NewsFeedQuery;
use App\Services\Templates\DefaultTemplateSeeder;
use App\Support\Provinces;
use Inertia\Inertia;
use Inertia\Response;

/** The Batch module: one reference, one or many connected accounts. */
class BatchController extends Controller
{
    public function index(
        DefaultTemplateSeeder $seeder,
        SimediaCache $cache,
        NewsFeedQuery $newsFeed,
        InstagramPostFeedQuery $postFeed,
    ): Response {
        $user = request()->user();
        $seeder->ensureSeededFor($user);
        $accounts = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->orderBy('id')
            ->get();
        $provinces = $accounts->pluck('location')->filter()->unique()->values()->all();

        return Inertia::render('batch', [
            'accounts' => $accounts->map(fn (InstagramAccount $account): array => [
                'id' => $account->id,
                'handle' => $account->displayHandle(),
                'location' => $account->location,
                'location_id' => Provinces::idForName($account->location),
                'template_id' => $account->template_id,
                'profile_picture_url' => $account->publicProfilePictureUrl(),
            ])->values(),
            'news' => $newsFeed->forProvinces($provinces)->map(fn (NewsItem $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'source' => $item->source,
                'url' => $item->url,
                'image_url' => $item->image_url,
                'scope' => $item->scope?->value ?? 'local',
                'location_id' => $item->location_id,
                'published_at' => $item->published_at?->toIso8601String(),
            ])->values(),
            'posts' => $postFeed->forProvinces($provinces)->map(fn (InstagramPost $post): array => [
                'id' => $post->id,
                'title' => $post->caption,
                'source' => InstagramPostFeedQuery::displaySource($post),
                'url' => 'https://www.instagram.com/p/'.$post->short_code.'/',
                'image_url' => $post->image_urls[0] ?? null,
                'type' => $post->type,
                'scope' => 'instagram',
                'location' => $post->location,
                'usable' => $post->usable,
                'published_at' => $post->published_at?->toIso8601String(),
            ])->values(),
            'customTemplates' => $cache->templates($user->id),
            'batches' => ContentBatch::query()
                ->where('user_id', $user->id)
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (ContentBatch $batch): array => [
                    'id' => $batch->id,
                    'title' => $batch->title,
                    'format' => $batch->format,
                    'slide_count' => $batch->slide_count,
                    'image_style' => $batch->image_style,
                    'status' => $batch->status,
                    'total' => $batch->total,
                    'completed' => $batch->completed,
                    'failed' => $batch->failed,
                    'created_at' => $batch->created_at?->toIso8601String(),
                ])->values(),
        ]);
    }
}
