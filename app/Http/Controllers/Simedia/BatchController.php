<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\NewsItem;
use App\Models\Template;
use App\Services\Templates\DefaultTemplateSeeder;
use App\Support\Provinces;
use Inertia\Inertia;
use Inertia\Response;

/** The Batch module: one reference, one or many connected accounts. */
class BatchController extends Controller
{
    public function index(DefaultTemplateSeeder $seeder): Response
    {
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
                'location_id' => collect(Provinces::all())->firstWhere('name', $account->location)['id'] ?? null,
                'template_id' => $account->template_id,
                'profile_picture_url' => $account->profile_picture_url,
            ])->values(),
            'news' => (function () use ($provinces) {
                $locationIds = collect(Provinces::all())->whereIn('name', $provinces)->pluck('id')->all();
                $national = NewsItem::query()->where('scope', 'national')->orderByDesc('published_at')->limit(20)->get();
                $local = $locationIds === []
                    ? collect()
                    : NewsItem::query()
                        ->where('scope', 'local')
                        ->whereIn('location_id', $locationIds)
                        ->orderByDesc('published_at')
                        ->get()
                        ->groupBy('location_id')
                        ->flatMap(fn ($items) => $items->take(20));

                return $national->concat($local)->sortByDesc('published_at')->values();
            })()->map(fn (NewsItem $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'source' => $item->source,
                'url' => $item->url,
                'image_url' => $item->image_url,
                'scope' => $item->scope?->value ?? 'local',
                'location_id' => $item->location_id,
                'published_at' => $item->published_at?->toIso8601String(),
            ])->values(),
            'posts' => InstagramPost::query()->whereIn('location', $provinces)->orderByDesc('likes')->limit(20)->get()->map(fn (InstagramPost $post): array => [
                'id' => $post->id,
                'title' => $post->caption,
                'source' => 'Instagram',
                'url' => 'https://www.instagram.com/p/'.$post->short_code.'/',
                'image_url' => $post->image_urls[0] ?? null,
                'type' => $post->type,
                'scope' => 'instagram',
                'location' => $post->location,
                'published_at' => $post->published_at?->toIso8601String(),
            ])->values(),
            'customTemplates' => TemplateResource::collection(
                Template::query()->where('user_id', $user->id)->orderBy('name')->get()
            )->resolve(),
            'batches' => ContentBatch::query()
                ->where('user_id', $user->id)
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (ContentBatch $batch): array => [
                    'id' => $batch->id,
                    'title' => $batch->title,
                    'status' => $batch->status,
                    'total' => $batch->total,
                    'completed' => $batch->completed,
                    'failed' => $batch->failed,
                    'created_at' => $batch->created_at?->toIso8601String(),
                ])->values(),
        ]);
    }
}
